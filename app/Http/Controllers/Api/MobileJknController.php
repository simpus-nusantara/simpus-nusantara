<?php

namespace App\Http\Controllers\Api;

use App\Bpjs\BpjsClient;
use App\Bpjs\BpjsException;
use App\Enums\TahapKunjungan;
use App\Http\Controllers\Controller;
use App\Jobs\KirimPcareJob;
use App\Jobs\LengkapiPasienJob;
use App\Models\AuditLog;
use App\Models\Integrasi;
use App\Models\Kunjungan;
use App\Models\Nakes;
use App\Models\NakesJadwal;
use App\Models\NomorUrut;
use App\Models\Pasien;
use App\Models\Poli;
use App\Models\Puskesmas;
use App\Models\Registrasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Layanan Antrean FKTP yang dipanggil BPJS untuk Mobile JKN: autentikasi, ambil antrean, status, sisa antrean, batal,
 * dan pendaftaran peserta baru. Balasan selalu {response, metadata{message, code}}; penolakan bisnis berkode 201 (HTTP 400), pasien baru berkode 202.
 */
class MobileJknController extends Controller
{
    private const TOKEN_MENIT = 60;

    private const SELESAI = [TahapKunjungan::Selesai, TahapKunjungan::Batal, TahapKunjungan::TidakHadir];

    public static function kunciToken(string $token): string
    {
        return 'mjkn:token:'.hash('sha256', $token);
    }

    /** @param  array<string, mixed>  $isi */
    private function ok(array $isi): JsonResponse
    {
        return response()->json(['response' => $isi, 'metadata' => ['message' => 'Ok', 'code' => 200]]);
    }

    private function gagal(string $pesan, int $kode = 201): JsonResponse
    {
        return response()->json(['metadata' => ['message' => $pesan, 'code' => $kode]], $kode === 201 ? 400 : $kode);
    }

    /** Header x-username dan x-password dicocokkan ke pengaturan BPJS semua puskesmas; hasilnya token satu jam. */
    public function auth(Request $request): JsonResponse
    {
        $nama = (string) $request->header('x-username');
        $sandi = (string) $request->header('x-password');

        if ($nama !== '' && $sandi !== '') {
            foreach (Integrasi::withoutGlobalScopes()->where('jenis', 'bpjs')->get() as $integrasi) {
                $dikenal = ($integrasi->pengaturan['status'] ?? '') === 'Aktif'
                    && ($integrasi->pengaturan['mjkn_username'] ?? '') !== ''
                    && ($integrasi->rahasia['mjkn_password'] ?? '') !== ''
                    && hash_equals((string) $integrasi->pengaturan['mjkn_username'], $nama)
                    && hash_equals((string) $integrasi->rahasia['mjkn_password'], $sandi);

                if ($dikenal) {
                    $token = Str::random(64);
                    Cache::put(self::kunciToken($token), (string) $integrasi->getAttribute('puskesmas_id'), now()->addMinutes(self::TOKEN_MENIT));

                    return $this->ok(['token' => $token]);
                }
            }
        }

        return response()->json(['metadata' => ['message' => 'Username atau Password Tidak Sesuai', 'code' => 201]], 401);
    }

    public function ambilV1(Request $request): JsonResponse
    {
        return $this->ambil($request, hanyaHariIni: true);
    }

    public function ambilV2(Request $request): JsonResponse
    {
        return $this->ambil($request, hanyaHariIni: false);
    }

    private function ambil(Request $request, bool $hanyaHariIni): JsonResponse
    {
        $kartu = $this->kartu($request->input('nomorkartu'));
        $tanggal = (string) $request->input('tanggalperiksa');

        foreach ([
            [$kartu === '', 'Nomor Kartu Tidak Boleh Kosong'],
            [strlen($kartu) !== 13, 'Nomor Kartu Tidak Sesuai'],
            [blank($request->input('kodepoli')), 'Kode Poli Tidak Boleh Kosong'],
            [$tanggal === '', 'Tanggal Tidak Boleh Kosong'],
            [! $this->tanggalSah($tanggal), 'Format Tanggal Tidak Sesuai, format yang benar adalah yyyy-mm-dd'],
        ] as [$salah, $pesan]) {
            if ($salah) {
                return $this->gagal($pesan);
            }
        }

        // Tanggal dan jam tutup mengikuti waktu setempat puskesmas, bukan zona server.
        $sekarang = now(Puskesmas::find(Context::get('puskesmas_id'))?->zona_waktu);
        $hariIni = $sekarang->copy()->startOfDay();
        $tgl = Carbon::parse($tanggal, $sekarang->getTimezone())->startOfDay();
        if ($tgl->lt($hariIni)) {
            return $this->gagal('Tanggal Periksa Tidak Berlaku Mundur');
        }
        if ($tgl->gt($hanyaHariIni ? $hariIni : $hariIni->copy()->addDay())) {
            return $this->gagal($hanyaHariIni ? 'Tanggal Periksa Hanya Berlaku Hari Ini' : 'Tanggal Periksa Tidak Boleh Lebih Dari 1 Hari');
        }

        $poli = Poli::where('arsip', false)->where('jenis', 'Pelayanan')->where('bpjs', (string) $request->input('kodepoli'))->first();
        if ($poli === null) {
            return $this->gagal('Poli Tidak Ditemukan');
        }

        $nakes = Nakes::where('arsip', false)->whereRaw('lower(kode_bpjs) = ?', [mb_strtolower((string) $request->input('kodedokter'))])->first();
        if ($nakes === null) {
            return $this->gagal('Dokter Tidak Ditemukan');
        }

        $jam = preg_replace('/\s+/', '', (string) $request->input('jampraktek'));
        $jadwal = NakesJadwal::where(['nakes_id' => $nakes->getKey(), 'poli_id' => $poli->getKey(), 'hari' => $tgl->dayOfWeekIso])->get()
            ->first(fn (NakesJadwal $j) => "{$j->mulai}-{$j->selesai}" === $jam);
        if ($jadwal === null) {
            return $this->gagal("Jadwal Dokter {$nakes->nama} Tersebut Belum tersedia, Silahkan Reschedule Tanggal dan Jam Praktek Lainnya");
        }
        if ($tgl->isSameDay($hariIni) && $sekarang->format('H:i') > $jadwal->selesai) {
            return $this->gagal('Pendaftaran ke Poli Ini Sedang Tutup');
        }

        $pasien = $this->pasienUntuk((string) $request->input('nik'), $kartu);
        if (! $pasien instanceof Pasien) {
            // 202 = pasien baru: Mobile JKN lalu mengirim identitasnya ke layanan peserta.
            return $this->gagal($pasien, 202);
        }

        $batas = fn () => Kunjungan::where('poli_id', $poli->getKey())->where('tanggal', $tgl->toDateString())->where('tahap', '!=', TahapKunjungan::Batal->value);

        if ($batas()->where('pasien_id', $pasien->getKey())->exists()) {
            return $this->gagal('Nomor Antrean Hanya Dapat Diambil 1 Kali Pada Tanggal dan Poli Yang Sama');
        }

        if ((int) $jadwal->kuota === 0) {
            return $this->gagal("Quota Mobile JKN Untuk Tanggal {$tanggal} Sudah Penuh / Tutup");
        }

        $kunjungan = DB::transaction(function () use ($request, $poli, $nakes, $pasien, $tgl, $kartu, $jadwal, $batas): ?Kunjungan {
            // Kuota dihitung di dalam transaksi setelah penghitung nomor terkunci, supaya dua antrean bersamaan tidak sama-sama lolos.
            $nomor = NomorUrut::ambil("antrean:{$poli->getKey()}:{$tgl->toDateString()}");
            $terpakai = $batas()->where('nakes_id', $nakes->getKey())->where('jenis_daftar', 'Mobile JKN')->count();
            if ($terpakai >= (int) $jadwal->kuota) {
                return null;
            }

            $registrasi = Registrasi::create([
                'pasien_id' => $pasien->getKey(),
                'tanggal' => $tgl->toDateString(),
                'no_registrasi' => Registrasi::nomorBaru($tgl->toDateString(), [$poli->nama]),
                'jaminan' => 'BPJS',
                'pj_nama' => $pasien->nama,
                'pj_hubungan' => 'Pasien Sendiri',
            ]);

            if ($pasien->no_bpjs !== $kartu) {
                $pasien->update(['no_bpjs' => $kartu, 'jaminan' => 'BPJS']);
            }

            $kunjungan = Kunjungan::create([
                'registrasi_id' => $registrasi->getKey(),
                'pasien_id' => $pasien->getKey(),
                'poli_id' => $poli->getKey(),
                'nakes_id' => $nakes->getKey(),
                'tanggal' => $tgl->toDateString(),
                'no_antrean' => sprintf('%s-%03d', $poli->awalan, $nomor),
                'jaminan' => 'BPJS',
                'keluhan' => Str::limit(trim((string) $request->input('keluhan')), 500, '') ?: null,
                'tahap' => TahapKunjungan::Online,
                'pj_nama' => $pasien->nama,
                'pj_hubungan' => 'Pasien Sendiri',
                'jenis_daftar' => 'Mobile JKN',
            ]);
            $kunjungan->forceFill(['no_antrean_bpjs' => $kunjungan->no_antrean])->save();
            AuditLog::catat('buat', 'Kunjungan', (string) $kunjungan->getKey(), detail: ['sumber' => 'Mobile JKN', 'no_antrean' => $kunjungan->no_antrean]);
            KirimPcareJob::jadwalkan($kunjungan);

            return $kunjungan;
        }, 3);

        if ($kunjungan === null) {
            return $this->gagal("Quota Mobile JKN Untuk Tanggal {$tanggal} Sudah Penuh");
        }

        return $this->ok([
            'nomorantrean' => $kunjungan->no_antrean_bpjs,
            'angkaantrean' => (int) substr($kunjungan->no_antrean, strrpos($kunjungan->no_antrean, '-') + 1),
            'namapoli' => $poli->nama,
            'sisaantrean' => (string) $this->sisa($kunjungan),
            'antreanpanggil' => $this->terpanggil($kunjungan),
            'keterangan' => 'Apabila antrean terlewat harap mengambil antrean kembali.',
        ]);
    }

    public function status(string $kodepoli, string $tanggal): JsonResponse
    {
        if (! $this->tanggalSah($tanggal)) {
            return $this->gagal('Format Tanggal Tidak Sesuai, format yang benar adalah yyyy-mm-dd');
        }

        $poli = Poli::where('arsip', false)->where('jenis', 'Pelayanan')->where('bpjs', $kodepoli)->first();
        if ($poli === null) {
            return $this->gagal('Poli Tidak Ditemukan');
        }

        $tgl = Carbon::parse($tanggal);
        $jadwal = NakesJadwal::with('nakes')->where(['poli_id' => $poli->getKey(), 'hari' => $tgl->dayOfWeekIso])->orderBy('mulai')->get()
            ->filter(fn (NakesJadwal $j) => filled($j->nakes?->kode_bpjs));

        if ($jadwal->isEmpty()) {
            return $this->gagal('Jadwal Dokter Tidak Ditemukan');
        }

        return $this->ok($jadwal->map(function (NakesJadwal $j) use ($poli, $tgl): array {
            $antrean = Kunjungan::where(['poli_id' => $poli->getKey(), 'nakes_id' => $j->nakes_id])->where('tanggal', $tgl->toDateString())->where('tahap', '!=', TahapKunjungan::Batal->value);

            return [
                'namapoli' => $poli->nama,
                'totalantrean' => (clone $antrean)->count(),
                'sisaantrean' => (clone $antrean)->whereNotIn('tahap', array_map(fn (TahapKunjungan $t) => $t->value, self::SELESAI))->count(),
                'antreanpanggil' => (clone $antrean)->whereNotNull('dipanggil_at')->orderByDesc('dipanggil_at')->value('no_antrean') ?? '-',
                'keterangan' => '',
                'kodedokter' => ctype_digit((string) $j->nakes->kode_bpjs) ? (int) $j->nakes->kode_bpjs : $j->nakes->kode_bpjs,
                'namadokter' => $j->nakes->nama,
                'jampraktek' => "{$j->mulai}-{$j->selesai}",
            ];
        })->values()->all());
    }

    public function sisaPeserta(string $nomorkartu, string $kodepoli, string $tanggal): JsonResponse
    {
        $kunjungan = $this->cariAntrean($this->kartu($nomorkartu), $tanggal, $kodepoli);

        if ($kunjungan === null) {
            return $this->gagal('Antrean Tidak Ditemukan');
        }

        return $this->ok([
            'nomorantrean' => $kunjungan->no_antrean_bpjs ?: $kunjungan->no_antrean,
            'namapoli' => $kunjungan->poli->nama,
            'sisaantrean' => (string) $this->sisa($kunjungan),
            'antreanpanggil' => $this->terpanggil($kunjungan),
            'keterangan' => '',
        ]);
    }

    public function batal(Request $request): JsonResponse
    {
        $kartu = $this->kartu($request->input('nomorkartu'));
        if ($kartu === '') {
            return $this->gagal('Nomor Kartu Tidak Boleh Kosong');
        }
        if (! $this->tanggalSah((string) $request->input('tanggalperiksa'))) {
            return $this->gagal('Tanggal Periksa Tidak Boleh Kosong');
        }

        $kunjungan = $this->cariAntrean($kartu, (string) $request->input('tanggalperiksa'), $request->input('kodepoli'), termasukBatal: true);
        if ($kunjungan === null) {
            return $this->gagal('Antrean Tidak Ditemukan');
        }
        if ($kunjungan->tahap === TahapKunjungan::Batal) {
            return $this->gagal('Antrean Tidak Ditemukan atau Sudah Dibatalkan');
        }
        // Setelah check-in pasien sudah dalam pelayanan; pembatalan menjadi urusan loket.
        if (! in_array($kunjungan->tahap, [TahapKunjungan::Online, TahapKunjungan::Terdaftar], true)) {
            return $this->gagal('Pasien Sudah Dilayani, Antrean Tidak Dapat Dibatalkan');
        }

        $kunjungan->update(['tahap' => TahapKunjungan::Batal]);
        AuditLog::catat('batal', 'Kunjungan', (string) $kunjungan->getKey(), detail: ['sumber' => 'Mobile JKN']);

        return response()->json(['metadata' => ['message' => 'Ok', 'code' => 200]]);
    }

    /** Pendaftaran peserta JKN baru dari Mobile JKN. */
    public function peserta(Request $request): JsonResponse
    {
        foreach ([
            'nomorkartu' => 'Nomor Kartu', 'nik' => 'Nik', 'nomorkk' => 'Nomor KK', 'nama' => 'Nama', 'tanggallahir' => 'Tanggal Lahir',
            'jeniskelamin' => 'Jenis Kelamin', 'alamat' => 'Alamat', 'kodeprop' => 'Kode Propinsi', 'namaprop' => 'Nama Propinsi',
            'kodedati2' => 'Kode Dati 2', 'namadati2' => 'Nama Dati 2', 'kodekec' => 'Kode Kecamatan', 'namakec' => 'Nama Kecamatan',
            'kodekel' => 'Kode Kelurahan', 'namakel' => 'Nama Kelurahan', 'rt' => 'RT', 'rw' => 'RW',
        ] as $kunci => $label) {
            if (blank($request->input($kunci))) {
                return $this->gagal("{$label} Belum Diisi");
            }
        }

        $kartu = $this->kartu($request->input('nomorkartu'));
        $nik = preg_replace('/\D/', '', (string) $request->input('nik'));
        $lahir = (string) $request->input('tanggallahir');

        foreach ([
            [strlen($kartu) !== 13, 'Format Nomor Kartu Tidak Sesuai'],
            [strlen($nik) !== 16, 'Format NIK Tidak Sesuai'],
            [! $this->tanggalSah($lahir) || $lahir > now()->toDateString(), 'Format Tanggal Lahir Tidak Sesuai'],
            [! in_array(strtoupper((string) $request->input('jeniskelamin')), ['L', 'P'], true), 'Format Jenis Kelamin Tidak Sesuai'],
        ] as [$salah, $pesan]) {
            if ($salah) {
                return $this->gagal($pesan);
            }
        }

        if (Pasien::where('arsip', false)->where(fn ($w) => $w->where('nik', $nik)->orWhere('no_bpjs', $kartu))->exists()) {
            return $this->gagal('Data Peserta Sudah Pernah Dientrikan');
        }

        $kelurahan = (string) $request->input('kodekel');
        $pasien = Pasien::create([
            'no_rm' => sprintf('%06d', NomorUrut::ambil('rm')),
            'nik' => $nik,
            'no_kk' => preg_replace('/\D/', '', (string) $request->input('nomorkk')) ?: null,
            'no_bpjs' => $kartu,
            'nama' => Str::limit(trim((string) $request->input('nama')), 120, ''),
            'jk' => strtoupper((string) $request->input('jeniskelamin')),
            'tgl_lahir' => $lahir,
            'alamat' => Str::limit(trim((string) $request->input('alamat')), 255, ''),
            'rt' => substr(preg_replace('/\D/', '', (string) $request->input('rt')), 0, 3) ?: null,
            'rw' => substr(preg_replace('/\D/', '', (string) $request->input('rw')), 0, 3) ?: null,
            'wilayah_kode' => DB::table('wilayah')->where('kode', $kelurahan)->exists() ? $kelurahan : null,
            'telepon' => $request->input('nohp') ? Str::limit(trim((string) $request->input('nohp')), 30, '') : null,
            'jaminan' => 'BPJS',
        ]);
        LengkapiPasienJob::dispatch((string) Context::get('puskesmas_id'), (string) $pasien->getKey())->afterCommit();

        return response()->json(['metadata' => ['message' => 'Ok', 'code' => 200]]);
    }

    /** Pasien lokal menurut NIK atau nomor kartu; yang belum ada dibuat dari data kepesertaan PCare. @return Pasien|string pasien, atau pesan penolakan */
    private function pasienUntuk(string $nik, string $kartu): Pasien|string
    {
        $nik = preg_replace('/\D/', '', $nik) ?? '';
        $ada = Pasien::where('arsip', false)->where(fn ($w) => $w->where('no_bpjs', $kartu)->when(strlen($nik) === 16, fn ($q) => $q->orWhere('nik', $nik)))->first();
        if ($ada instanceof Pasien) {
            return $ada;
        }

        try {
            $h = BpjsClient::buat()->panggil('pcare', strlen($nik) === 16 ? "peserta/nik/{$nik}" : "peserta/{$kartu}");
        } catch (BpjsException) {
            return 'Peserta Tidak Ditemukan, Silahkan Daftarkan Peserta Terlebih Dahulu';
        }

        $p = is_array($h['isi']) ? $h['isi'] : [];
        if (! $h['ok'] || blank($p['nama'] ?? null) || ! preg_match('/^\d{2}-\d{2}-\d{4}$/', (string) ($p['tglLahir'] ?? ''))) {
            return 'Peserta Tidak Ditemukan, Silahkan Daftarkan Peserta Terlebih Dahulu';
        }

        $baru = Pasien::create([
            'no_rm' => sprintf('%06d', NomorUrut::ambil('rm')),
            'nik' => strlen($nik) === 16 ? $nik : null,
            'no_bpjs' => $kartu,
            'nama' => Str::limit((string) $p['nama'], 120, ''),
            'jk' => ($p['sex'] ?? 'L') === 'P' ? 'P' : 'L',
            'tgl_lahir' => Carbon::createFromFormat('d-m-Y', $p['tglLahir'])->toDateString(),
            'telepon' => filled($p['noHP'] ?? null) ? Str::limit((string) $p['noHP'], 30, '') : null,
            'jaminan' => 'BPJS',
        ]);
        LengkapiPasienJob::dispatch((string) Context::get('puskesmas_id'), (string) $baru->getKey())->afterCommit();

        return $baru;
    }

    private function cariAntrean(string $kartu, string $tanggal, mixed $kodepoli, bool $termasukBatal = false): ?Kunjungan
    {
        if ($kartu === '' || ! $this->tanggalSah($tanggal)) {
            return null;
        }

        return Kunjungan::with('poli')
            ->whereHas('pasien', fn ($w) => $w->where('no_bpjs', $kartu))
            ->where('tanggal', $tanggal)
            ->when(filled($kodepoli), fn ($q) => $q->whereHas('poli', fn ($w) => $w->where('bpjs', (string) $kodepoli)))
            ->when(! $termasukBatal, fn ($q) => $q->where('tahap', '!=', TahapKunjungan::Batal->value))
            ->orderByDesc('created_at')->first();
    }

    /** Jumlah antrean di depan pada poli dan dokter yang sama yang belum selesai. */
    private function sisa(Kunjungan $k): int
    {
        return Kunjungan::where(['poli_id' => $k->poli_id, 'nakes_id' => $k->nakes_id])->where('tanggal', $k->tanggal->toDateString())
            ->where('no_antrean', '<', $k->no_antrean)
            ->whereNotIn('tahap', array_map(fn (TahapKunjungan $t) => $t->value, self::SELESAI))->count();
    }

    private function terpanggil(Kunjungan $k): string
    {
        return (string) (Kunjungan::where(['poli_id' => $k->poli_id, 'nakes_id' => $k->nakes_id])->where('tanggal', $k->tanggal->toDateString())
            ->whereNotNull('dipanggil_at')->orderByDesc('dipanggil_at')->value('no_antrean') ?? '-');
    }

    private function kartu(mixed $nomor): string
    {
        $angka = preg_replace('/\D/', '', (string) $nomor) ?? '';

        return strlen($angka) > 13 ? substr($angka, -13) : $angka;
    }

    private function tanggalSah(string $tanggal): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) === 1 && Carbon::hasFormat($tanggal, 'Y-m-d') && Carbon::createFromFormat('Y-m-d', $tanggal)->format('Y-m-d') === $tanggal;
    }
}
