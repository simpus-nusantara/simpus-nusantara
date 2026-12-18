<?php

namespace App\Bpjs\Pcare;

use App\Bpjs\BpjsClient;
use App\Bpjs\BpjsException;
use App\Enums\TahapKunjungan;
use App\Models\BpjsPengiriman;
use App\Models\Kunjungan;
use App\Models\Pemeriksaan;

/**
 * Mengirim satu kunjungan BPJS ke PCare dan Antrean FKTP sesuai urutan ketergantungan:
 * antrean → peserta → pendaftaran → kunjungan → tindakan, obat, MCU.
 *
 * Idempoten: langkah yang sudah terkirim dilewati, jadi aman dipanggil berulang dari tiap titik alur.
 * Kegagalan sementara (tak tersambung, 5xx) menghentikan proses dan ditandai lewat {@see self::$perluUlang}.
 */
class PengirimPcare
{
    public bool $perluUlang = false;

    /** @var array{terkirim: int, gagal: int, dilewati: int} */
    private array $ringkas = ['terkirim' => 0, 'gagal' => 0, 'dilewati' => 0];

    public function __construct(private BpjsClient $client, private ?string $nohpCadangan = null) {}

    /** Hanya kunjungan peserta BPJS ber-kartu 13 digit di poli ber-kode BPJS, selain order lab dan yang batal. */
    public static function layak(Kunjungan $k): bool
    {
        $k->loadMissing('pasien', 'poli');

        return $k->jaminan === 'BPJS'
            && ! $k->lab_permintaan
            && ! in_array($k->tahap, [TahapKunjungan::Batal, TahapKunjungan::TidakHadir], true)
            && preg_match('/^\d{13}$/', (string) $k->pasien?->no_bpjs) === 1
            && filled($k->poli?->bpjs);
    }

    /** @return array{terkirim: int, gagal: int, dilewati: int} */
    public function kirim(Kunjungan $k): array
    {
        $k->loadMissing('pasien', 'poli', 'nakes', 'registrasi.asesmen', 'pemeriksaan.pemberiLayanan');
        $this->perluUlang = false;

        if (! self::layak($k)) {
            return $this->ringkas;
        }

        $this->antrean($k);
        if ($k->tahap === TahapKunjungan::Online) {
            return $this->ringkas;
        }

        if (! $this->peserta($k) || ! $this->pendaftaran($k)) {
            return $this->ringkas;
        }

        $p = $k->pemeriksaan;
        if (! $p instanceof Pemeriksaan || ! $p->terkunci || ! $this->kunjungan($k, $p)) {
            return $this->ringkas;
        }

        $this->tindakan($k, $p);
        $this->obat($k, $p);
        $this->mcu($k);

        return $this->ringkas;
    }

    /** Antrean FKTP tidak menghalangi pendaftaran: gagalnya hanya dicatat dan dicoba lagi pada proses berikutnya. */
    private function antrean(Kunjungan $k): void
    {
        if (! $this->client->siap('antrol')) {
            return;
        }

        $payload = Payload::antrean($k, $this->nohpCadangan);
        if ($payload === null || blank($payload['nohp'])) {
            $this->catat($k, 'antrean', '', ['status' => BpjsPengiriman::DILEWATI, 'pesan_galat' => 'Dokter, kode BPJS dokter, jadwal praktik, atau nomor telepon belum lengkap.']);

            return;
        }

        $this->langkah($k, 'antrean', '', 'antrol', 'POST', 'antrean/add', $payload);
    }

    /** Cek kepesertaan: aktif dan faskes tingkat 1 peserta, yang dibutuhkan pendaftaran. */
    private function peserta(Kunjungan $k): bool
    {
        $baris = $this->baris($k, 'peserta', '');
        if ($baris->status === BpjsPengiriman::TERKIRIM && filled($k->kd_provider)) {
            return true;
        }

        $baris->fill(['percobaan' => $baris->percobaan + 1]);
        $h = $this->ambil('pcare', 'peserta/'.$k->pasien->no_bpjs);
        $isi = is_array($h['isi']) ? $h['isi'] : [];

        if (! $h['ok'] || $isi === []) {
            $this->selesaikan($baris, $h, null, ['pesan_galat' => $h['pesan'] ?: 'Peserta tidak ditemukan di BPJS.']);

            return false;
        }

        if (($isi['aktif'] ?? true) === false) {
            $this->selesaikan($baris, $h, null, ['status' => BpjsPengiriman::GAGAL, 'pesan_galat' => 'Kepesertaan BPJS tidak aktif'.(isset($isi['ketAktif']) ? ": {$isi['ketAktif']}" : '').'.']);

            return false;
        }

        $k->forceFill(['kd_provider' => $isi['kdProviderPst']['kdProvider'] ?? $k->kd_provider, 'nm_provider' => $isi['kdProviderPst']['nmProvider'] ?? $k->nm_provider])->save();
        $baris->fill(['respons' => ['pstProl' => $isi['pstProl'] ?? null, 'pstPrb' => $isi['pstPrb'] ?? null]]);
        $this->selesaikan($baris, $h, null, ['status' => BpjsPengiriman::TERKIRIM, 'terkirim_at' => now(), 'pesan_galat' => null]);

        return filled($k->kd_provider);
    }

    /** Menunggu asesmen (tanda vital) selesai; sesudah itu POST /pendaftaran dan simpan noUrut. */
    private function pendaftaran(Kunjungan $k): bool
    {
        if ($k->registrasi?->asesmen === null) {
            return false;
        }

        $hasil = $this->langkah($k, 'pendaftaran', '', 'pcare', 'POST', 'pendaftaran', Payload::pendaftaran($k), fn () => $this->pulihNoUrut($k));

        if ($hasil !== null) {
            $k->forceFill(['no_urut_bpjs' => $hasil])->save();
        }

        return filled($k->no_urut_bpjs);
    }

    private function kunjungan(Kunjungan $k, Pemeriksaan $p): bool
    {
        $baris = $this->baris($k, 'kunjungan', '');
        if ($baris->status === BpjsPengiriman::TERKIRIM && filled($k->no_kunjungan_bpjs)) {
            return true;
        }

        try {
            $payload = Payload::kunjungan($k, $p, $k->no_kunjungan_bpjs);
        } catch (DataTidakLengkap $e) {
            $this->catat($k, 'kunjungan', '', ['status' => BpjsPengiriman::GAGAL, 'pesan_galat' => $e->getMessage()]);

            return false;
        }

        $ubah = filled($k->no_kunjungan_bpjs);
        // PCare v3 menolak POST /kunjungan (404 "not registered for this service"); penulisan memakai /kunjungan/v1.
        $hasil = $this->langkah($k, 'kunjungan', '', 'pcare', $ubah ? 'PUT' : 'POST', 'kunjungan/v1', $payload, fn () => $this->pulihNoKunjungan($k));

        if ($hasil !== null) {
            $k->forceFill(['no_kunjungan_bpjs' => $ubah ? $k->no_kunjungan_bpjs : $hasil])->save();
        }

        return filled($k->no_kunjungan_bpjs);
    }

    private function tindakan(Kunjungan $k, Pemeriksaan $p): void
    {
        foreach ($p->tindakan ?? [] as $item) {
            $sub = 'tindakan:'.($item['kode'] ?? '');
            // Kode tindakan PCare selalu 5 karakter; selain itu tarif lokal yang tidak punya padanan BPJS.
            if (strlen((string) ($item['kode'] ?? '')) !== 5) {
                $this->catat($k, 'tindakan', $sub, ['status' => BpjsPengiriman::DILEWATI, 'pesan_galat' => 'Kode tindakan bukan kode PCare (5 karakter).']);

                continue;
            }

            if ($this->perluUlang) {
                return;
            }

            $this->langkah($k, 'tindakan', $sub, 'pcare', 'POST', 'tindakan', Payload::tindakan($k->no_kunjungan_bpjs, $item));
        }
    }

    private function obat(Kunjungan $k, Pemeriksaan $p): void
    {
        foreach ($p->resep ?? [] as $item) {
            $sub = 'obat:'.($item['obat_id'] ?? $item['kode'] ?? '');
            // PCare mensyaratkan kdObat minimal 8 karakter.
            if (strlen(trim((string) ($item['kode'] ?? ''))) < 8) {
                $this->catat($k, 'obat', $sub, ['status' => BpjsPengiriman::DILEWATI, 'pesan_galat' => 'Kode obat bukan kode PCare (minimal 8 karakter).']);

                continue;
            }

            if ($this->perluUlang) {
                return;
            }

            $this->langkah($k, 'obat', $sub, 'pcare', 'POST', 'obat/kunjungan', Payload::obat($k->no_kunjungan_bpjs, $item));
        }
    }

    /** MCU hanya untuk peserta Prolanis hipertensi (HT). */
    private function mcu(Kunjungan $k): void
    {
        $prol = BpjsPengiriman::where(['kunjungan_id' => $k->getKey(), 'tahap' => 'peserta'])->first()?->respons['pstProl'] ?? null;
        $kode = is_array($prol) ? ($prol['kdProgram'] ?? null) : $prol;

        if ($this->perluUlang || $kode !== 'HT') {
            return;
        }

        $this->langkah($k, 'mcu', '', 'pcare', 'POST', 'MCU', Payload::mcu($k, $k->no_kunjungan_bpjs));
    }

    /**
     * Satu panggilan ke BPJS beserta pencatatannya.
     *
     * @param  array<string, mixed>  $payload
     * @param  (callable(): ?string)|null  $pulih  dipanggil saat BPJS menjawab 412 (sudah dientri), mengembalikan kode yang sudah ada
     * @return string|null kode dari BPJS (noUrut, noKunjungan, kdTindakanSK, ...) bila terkirim
     */
    private function langkah(Kunjungan $k, string $tahap, string $sub, string $layanan, string $metode, string $path, array $payload, ?callable $pulih = null): ?string
    {
        $baris = $this->baris($k, $tahap, $sub);
        if ($baris->status === BpjsPengiriman::TERKIRIM && $metode === 'POST') {
            return $baris->kode_bpjs;
        }

        $baris->fill(['payload' => $payload, 'percobaan' => $baris->percobaan + 1]);
        $h = $this->client->kirim($layanan, $metode, $path, $payload);

        $kode = $h['ok'] ? self::ambilKode($h['isi']) : null;
        if (! $h['ok'] && $h['kode'] === 412 && $pulih !== null && ($kode = $pulih()) !== null) {
            $h = [...$h, 'ok' => true, 'pesan' => 'Sudah tercatat di BPJS; nomor dipulihkan.'];
        }

        // Layanan antrean membalas 200 tanpa nomor; sisanya (pendaftaran, kunjungan, ...) wajib menghasilkan kode.
        $ok = $h['ok'] && ($kode !== null || $metode !== 'POST' || in_array($tahap, ['antrean', 'panggil', 'batal', 'mcu'], true));
        $this->selesaikan($baris, $h, $kode, [
            'status' => $ok ? BpjsPengiriman::TERKIRIM : BpjsPengiriman::GAGAL,
            'terkirim_at' => $ok ? now() : null,
            'pesan_galat' => $ok ? null : ($h['pesan'] ?: 'BPJS tidak menjawab dengan kode yang diharapkan.'),
        ]);

        return $ok ? ($kode ?? '') : null;
    }

    /** GET ke BPJS; gangguan sambungan menjadi hasil `sementara`, bukan pengecualian. @return array{ok: bool, kode: int, pesan: string, isi: mixed, sementara?: bool} */
    private function ambil(string $layanan, string $path): array
    {
        try {
            return $this->client->panggil($layanan, $path);
        } catch (BpjsException $e) {
            return ['ok' => false, 'kode' => 0, 'pesan' => $e->getMessage(), 'isi' => null, 'sementara' => true];
        }
    }

    private function baris(Kunjungan $k, string $tahap, string $sub): BpjsPengiriman
    {
        return BpjsPengiriman::firstOrNew(['kunjungan_id' => $k->getKey(), 'tahap' => $tahap, 'sub_kunci' => $sub]);
    }

    /** @param  array<string, mixed>  $nilai */
    private function catat(Kunjungan $k, string $tahap, string $sub, array $nilai): void
    {
        $baris = $this->baris($k, $tahap, $sub);
        $baris->fill($nilai)->save();
        $this->ringkas[$nilai['status'] === BpjsPengiriman::DILEWATI ? 'dilewati' : 'gagal']++;
    }

    /**
     * @param  array{ok: bool, kode: int, pesan: string, isi: mixed, sementara: bool}|array{ok: bool, kode: int, pesan: string, isi: mixed}  $h
     * @param  array<string, mixed>  $nilai
     */
    private function selesaikan(BpjsPengiriman $baris, array $h, ?string $kode, array $nilai): void
    {
        $sementara = ! empty($h['sementara']) || (! $h['ok'] && ($h['kode'] >= 500 || $h['kode'] === 0));
        $nilai += ['status' => BpjsPengiriman::GAGAL];

        $baris->fill([...$nilai, 'kode_http' => $h['kode'] ?: null, 'kode_bpjs' => $kode ?? $baris->kode_bpjs])->save();

        if ($nilai['status'] === BpjsPengiriman::TERKIRIM) {
            $this->ringkas['terkirim']++;
        } else {
            $this->ringkas['gagal']++;
            $this->perluUlang = $this->perluUlang || $sementara;
        }
    }

    /** `response` PCare saat berhasil: {"message": "..."} atau [{"field":..., "message": "..."}]. */
    private static function ambilKode(mixed $isi): ?string
    {
        $pesan = is_array($isi) ? ($isi['message'] ?? $isi[0]['message'] ?? null) : null;

        return is_scalar($pesan) && trim((string) $pesan) !== '' ? trim((string) $pesan) : null;
    }

    private function pulihNoUrut(Kunjungan $k): ?string
    {
        $tanggal = Payload::tanggal($k->tanggal);

        for ($mulai = 0, $batas = 1; $mulai < $batas * 10 && $mulai < 500; $mulai += 10) {
            $h = $this->ambil('pcare', "pendaftaran/tglDaftar/{$tanggal}/{$mulai}/10");
            if (! $h['ok'] || ! is_array($h['isi'])) {
                return null;
            }
            $batas = max($batas, (int) ceil(((int) ($h['isi']['count'] ?? 0)) / 10));

            foreach ($h['isi']['list'] ?? [] as $item) {
                $poliCocok = ! isset($item['poli']['kdPoli']) || $item['poli']['kdPoli'] === $k->poli->bpjs;
                if (($item['peserta']['noKartu'] ?? null) === $k->pasien->no_bpjs && $poliCocok && filled($item['noUrut'] ?? null)) {
                    return (string) $item['noUrut'];
                }
            }
        }

        return null;
    }

    private function pulihNoKunjungan(Kunjungan $k): ?string
    {
        $h = $this->ambil('pcare', 'kunjungan/peserta/'.$k->pasien->no_bpjs);
        if (! $h['ok'] || ! is_array($h['isi'])) {
            return null;
        }

        foreach ($h['isi']['list'] ?? [] as $item) {
            $poli = $item['poli']['kdPoli'] ?? $item['poliKunjungan']['kdPoli'] ?? null;
            if (($item['tglKunjungan'] ?? null) === Payload::tanggal($k->tanggal) && $poli === $k->poli->bpjs && filled($item['noKunjungan'] ?? null)) {
                return (string) $item['noKunjungan'];
            }
        }

        return null;
    }

    /** Kirim status antrean ke BPJS: panggil (hadir/tidak hadir) atau batal. */
    public function statusAntrean(Kunjungan $k, string $aksi, ?string $alasan = null): void
    {
        $k->loadMissing('pasien', 'poli');
        $antrean = BpjsPengiriman::where(['kunjungan_id' => $k->getKey(), 'tahap' => 'antrean'])->first();

        // Hanya antrean yang sudah dikenal BPJS yang perlu dikabari.
        if ($antrean?->status !== BpjsPengiriman::TERKIRIM || ! $this->client->siap('antrol')) {
            return;
        }

        $dasar = ['tanggalperiksa' => $k->tanggal->toDateString(), 'kodepoli' => $k->poli->bpjs, 'nomorkartu' => $k->pasien->no_bpjs];

        match ($aksi) {
            'batal' => $this->langkah($k, 'batal', '', 'antrol', 'POST', 'antrean/batal', [...$dasar, 'alasan' => $alasan ?: 'Dibatalkan oleh puskesmas']),
            default => $this->langkah($k, 'panggil', $aksi, 'antrol', 'POST', 'antrean/panggil', [...$dasar, 'status' => $aksi === 'tidak_hadir' ? 2 : 1, 'waktu' => (int) round(microtime(true) * 1000)]),
        };
    }
}
