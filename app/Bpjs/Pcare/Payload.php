<?php

namespace App\Bpjs\Pcare;

use App\Models\Kunjungan;
use App\Models\NakesJadwal;
use App\Models\Pemeriksaan;
use App\Models\Puskesmas;
use Illuminate\Support\Carbon;

/** Pembentuk payload PCare dan Antrean FKTP dari satu kunjungan. Tidak memanggil BPJS. */
class Payload
{
    private const TTV_SEHAT = ['berat_badan' => 50, 'tinggi_badan' => 155, 'sistole' => 120, 'diastole' => 80, 'heart_rate' => 80, 'respiratory_rate' => 20, 'suhu' => 36];

    public static function sakit(Kunjungan $k): bool
    {
        return $k->poli?->getAttribute('jenis_poli') !== 'Poli Sehat';
    }

    public static function tanggal(Carbon|string $t): string
    {
        return Carbon::parse($t)->format('d-m-Y');
    }

    /** @return array<string, int|float> tanda vital, dengan nilai baku untuk poli sehat yang tidak mengukurnya. */
    private static function ttv(Kunjungan $k): array
    {
        $a = $k->registrasi?->asesmen;
        $ttv = array_fill_keys(array_keys(self::TTV_SEHAT), 0) + ['lingkar_perut' => 0];
        foreach (array_keys($ttv) as $kolom) {
            $ttv[$kolom] = (float) ($a?->getAttribute($kolom) ?? 0);
        }

        if (! self::sakit($k)) {
            foreach (self::TTV_SEHAT as $kolom => $baku) {
                $ttv[$kolom] = $ttv[$kolom] > 0 ? $ttv[$kolom] : $baku;
            }
        }

        return $ttv;
    }

    /** @return array<string, mixed> */
    public static function pendaftaran(Kunjungan $k): array
    {
        $t = self::ttv($k);

        return [
            'kdProviderPeserta' => $k->kd_provider,
            'tglDaftar' => self::tanggal($k->tanggal),
            'noKartu' => $k->pasien->no_bpjs,
            'kdPoli' => $k->poli->bpjs,
            'keluhan' => $k->keluhan,
            'kunjSakit' => self::sakit($k),
            'sistole' => (int) $t['sistole'],
            'diastole' => (int) $t['diastole'],
            'beratBadan' => (int) round($t['berat_badan']),
            'tinggiBadan' => (int) round($t['tinggi_badan']),
            'respRate' => (int) $t['respiratory_rate'],
            'lingkarPerut' => (int) round($t['lingkar_perut']),
            'heartRate' => (int) $t['heart_rate'],
            'rujukBalik' => 0,
            'kdTkp' => $k->kd_tkp,
        ];
    }

    /** @return array<string, mixed> */
    public static function kunjungan(Kunjungan $k, Pemeriksaan $p, ?string $noKunjungan = null): array
    {
        $t = self::ttv($k);
        $a = $k->registrasi?->asesmen;
        $sakit = self::sakit($k);
        $dokter = $p->pemberiLayanan ?? $k->nakes;

        if (blank($dokter?->getAttribute('kode_bpjs'))) {
            throw new DataTidakLengkap('Kode BPJS dokter pemberi layanan belum diisi (Konfigurasi → Tenaga Kesehatan).');
        }

        $diag = collect($p->getAttribute('diagnosa') ?? [])->pluck('kode')->filter()->values();
        if ($diag->isEmpty() && ! $sakit) {
            $diag = collect(['Z00']);
        }
        if ($diag->isEmpty()) {
            throw new DataTidakLengkap('Diagnosa belum diisi.');
        }

        $statusPulang = Pemetaan::statusPulang($p->getAttribute('status_pulang'), $k->kd_tkp);
        $keluhan = Pemetaan::teks($p->getAttribute('keluhan_utama') ?: $k->keluhan) ?: ($sakit ? '' : 'Konseling kesehatan');

        $terapiObat = collect($p->getAttribute('resep') ?? [])->pluck('nama')->filter()->implode(',');
        $nonObat = collect($p->getAttribute('tindakan') ?? [])->pluck('nama')
            ->reject(fn ($n) => preg_match('/jasa|tarif|biaya/i', (string) $n))->implode(',');

        return [
            'noKunjungan' => $noKunjungan,
            'noKartu' => $k->pasien->no_bpjs,
            'tglDaftar' => self::tanggal($k->tanggal),
            'kdPoli' => $k->poli->bpjs,
            'keluhan' => $keluhan,
            'kdSadar' => Pemetaan::kesadaran($a?->getAttribute('kesadaran')),
            'sistole' => (int) $t['sistole'],
            'diastole' => (int) $t['diastole'],
            'beratBadan' => (int) round($t['berat_badan']),
            'tinggiBadan' => (int) round($t['tinggi_badan']),
            'respRate' => (int) $t['respiratory_rate'],
            'heartRate' => (int) $t['heart_rate'],
            'lingkarPerut' => (int) round($t['lingkar_perut']),
            'kdStatusPulang' => $statusPulang,
            'tglPulang' => self::tanggal($p->getAttribute('pulang_at') ?? $k->tanggal),
            'kdDokter' => $dokter->getAttribute('kode_bpjs'),
            'kdDiag1' => $diag[0] ?? null,
            'kdDiag2' => $diag[1] ?? null,
            'kdDiag3' => $diag[2] ?? null,
            'kdPoliRujukInternal' => null,
            'rujukLanjut' => self::rujukLanjut($statusPulang, $p),
            'kdTacc' => (int) ($statusPulang === '4' ? ($p->rujukan_pcare['kdTacc'] ?? -1) : -1),
            'alasanTacc' => $statusPulang === '4' ? ($p->rujukan_pcare['alasanTacc'] ?? null) : null,
            'anamnesa' => Pemetaan::teks($keluhan, 10),
            'alergiMakan' => $p->getAttribute('alergi_makan') ?: '00',
            'alergiUdara' => $p->getAttribute('alergi_udara') ?: '00',
            'alergiObat' => $p->getAttribute('alergi_obat') ?: '00',
            'kdPrognosa' => Pemetaan::prognosa($p->getAttribute('prognosa')),
            'terapiObat' => $terapiObat === '' ? 'Tidak Ada' : Pemetaan::teks($terapiObat, 4),
            'terapiNonObat' => $nonObat === '' ? 'Tidak Ada' : Pemetaan::teks($nonObat, 4, '.'),
            'bmhp' => 'Tidak Ada',
            'suhu' => (int) round($t['suhu'] ?: 36),
        ];
    }

    /** @return array<string, mixed> */
    private static function rujukLanjut(string $statusPulang, Pemeriksaan $p): array
    {
        $kosong = ['kdppk' => null, 'tglEstRujuk' => null, 'subSpesialis' => ['kdSubSpesialis1' => null, 'kdSarana' => null], 'khusus' => null];

        if ($statusPulang !== '4') {
            return $kosong;
        }

        $r = (array) $p->getAttribute('rujukan_pcare');
        if (blank($r['kdppk'] ?? null) || blank($r['tglEstRujuk'] ?? null)) {
            throw new DataTidakLengkap('Faskes tujuan rujukan vertikal belum diisi (kdppk dan tanggal estimasi rujuk).');
        }

        $dasar = ['kdppk' => (string) $r['kdppk'], 'tglEstRujuk' => self::tanggal($r['tglEstRujuk'])];

        return blank($r['kdKhusus'] ?? null)
            ? [...$dasar, 'subSpesialis' => ['kdSubSpesialis1' => $r['kdSubSpesialis'] ?? null, 'kdSarana' => $r['kdSarana'] ?? null], 'khusus' => null]
            : [...$dasar, 'subSpesialis' => null, 'khusus' => ['kdKhusus' => $r['kdKhusus'], 'kdSubSpesialis' => $r['kdSubSpesialis'] ?? null, 'catatan' => (int) ($r['kdTacc'] ?? -1) === 3 ? null : ($r['catatan'] ?? '')]];
    }

    /** @param  array<string, mixed>  $item satu elemen Pemeriksaan::tindakan @return array<string, mixed> */
    public static function tindakan(string $noKunjungan, array $item): array
    {
        return [
            'kdTindakanSK' => 0,
            'noKunjungan' => $noKunjungan,
            'kdTindakan' => (string) $item['kode'],
            'biaya' => (int) ($item['tarif'] ?? 0) * max(1, (int) ($item['qty'] ?? 1)),
            'keterangan' => null,
            'hasil' => 1,
        ];
    }

    /** @param  array<string, mixed>  $item satu elemen Pemeriksaan::resep @return array<string, mixed> */
    public static function obat(string $noKunjungan, array $item): array
    {
        [$signa1, $signa2] = Pemetaan::signa($item['aturan'] ?? null);
        $jumlah = max(1, (int) ($item['qty'] ?? 1));

        return [
            'kdObatSK' => 0,
            'noKunjungan' => $noKunjungan,
            'racikan' => false,
            'kdRacikan' => null,
            'obatDPHO' => true,
            'kdObat' => (string) $item['kode'],
            'signa1' => $signa1,
            'signa2' => $signa2,
            'jmlObat' => $jumlah,
            'jmlPermintaan' => $jumlah,
            'nmObatNonDPHO' => (string) ($item['nama'] ?? ''),
        ];
    }

    /** @return array<string, mixed> MCU Prolanis: yang tercatat di SIMPUS hanya tekanan darah, sisanya 0 seperti KlikSimpus. */
    public static function mcu(Kunjungan $k, string $noKunjungan): array
    {
        $t = self::ttv($k);
        $nol = array_fill_keys(['darahRutinHemo', 'darahRutinLeu', 'darahRutinErit', 'darahRutinLaju', 'darahRutinHema', 'darahRutinTrom', 'lemakDarahHDL', 'lemakDarahLDL', 'lemakDarahChol', 'lemakDarahTrigli', 'gulaDarahSewaktu', 'gulaDarahPuasa', 'gulaDarahPostPrandial', 'gulaDarahHbA1c', 'fungsiHatiSGOT', 'fungsiHatiSGPT', 'fungsiHatiGamma', 'fungsiHatiProtKual', 'fungsiHatiAlbumin', 'fungsiGinjalCrea', 'fungsiGinjalUreum', 'fungsiGinjalAsam', 'fungsiJantungABI'], 0);

        return [
            'kdMCU' => 0,
            'noKunjungan' => $noKunjungan,
            'kdProvider' => $k->kd_provider,
            'tglPelayanan' => self::tanggal($k->tanggal),
            'tekananDarahSistole' => (int) $t['sistole'],
            'tekananDarahDiastole' => (int) $t['diastole'],
            'radiologiFoto' => null,
            ...$nol,
            'fungsiJantungEKG' => null,
            'fungsiJantungEcho' => null,
            'funduskopi' => null,
            'pemeriksaanLain' => null,
            'keterangan' => null,
        ];
    }

    /** @return array<string, mixed>|null null bila dokter atau jadwalnya belum ada di master */
    public static function antrean(Kunjungan $k, ?string $nohpCadangan): ?array
    {
        // Loket dan anjungan boleh mendaftar tanpa memilih dokter: antrean BPJS memakai dokter yang berjadwal hari itu.
        $jadwal = NakesJadwal::with('nakes')->where(['poli_id' => $k->poli_id, 'hari' => $k->tanggal->dayOfWeekIso])
            ->when($k->getAttribute('nakes_id'), fn ($q, $id) => $q->where('nakes_id', $id))
            ->orderBy('mulai')->get()
            ->filter(fn (NakesJadwal $j) => filled($j->nakes?->kode_bpjs) && ! $j->nakes->arsip);

        // Jam praktik ditulis dalam waktu setempat puskesmas.
        $jam = now(Puskesmas::find($k->getAttribute('puskesmas_id'))?->zona_waktu)->format('H:i');
        $sesi = $jadwal->first(fn (NakesJadwal $j) => $j->mulai <= $jam && $jam <= $j->selesai) ?? $jadwal->first();
        if (! $sesi instanceof NakesJadwal) {
            return null;
        }
        $dokter = $sesi->nakes;

        $nomor = (string) ($k->no_antrean_bpjs ?: $k->no_antrean);

        return [
            'nomorkartu' => $k->pasien->no_bpjs,
            'nik' => $k->pasien->nik,
            'nohp' => $k->pasien->telepon ?: $nohpCadangan,
            'kodepoli' => $k->poli->bpjs,
            'namapoli' => $k->poli->nama,
            'norm' => $k->pasien->no_rm,
            'tanggalperiksa' => $k->tanggal->toDateString(),
            'kodedokter' => $dokter->kode_bpjs,
            'namadokter' => $dokter->nama,
            'jampraktek' => "{$sesi->mulai}-{$sesi->selesai}",
            'nomorantrean' => $nomor,
            'angkaantrean' => (int) preg_replace('/\D/', '', substr($k->no_antrean, strrpos($k->no_antrean, '-') ?: 0)),
            'keterangan' => '',
        ];
    }
}
