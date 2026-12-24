<?php

namespace App\Http\Controllers\Antrean;

use App\Enums\TahapKunjungan;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnjunganAmbilRequest;
use App\Http\Requests\AnjunganCekRequest;
use App\Jobs\KirimPcareJob;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\NakesJadwal;
use App\Models\Pasien;
use App\Models\Poli;
use App\Models\Puskesmas;
use App\Models\Registrasi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Anjungan mandiri: pasien lama memasukkan NIK atau nomor BPJS, lalu check-in atau mengambil nomor antrean.
 * Karena tanpa login, identitas pasien di sesi hanya berlaku beberapa menit.
 */
class AnjunganController extends Controller
{
    private const SESI = 'anjungan';

    private const MENIT = 3;

    /** Antrean yang sudah berakhir: pasien boleh mengambil nomor lagi di poli yang sama. */
    private const BERAKHIR = [TahapKunjungan::Selesai, TahapKunjungan::Batal, TahapKunjungan::TidakHadir];

    public function awal(Request $request, string $token): View
    {
        $request->session()->forget(self::SESI);

        return view('anjungan.awal', ['puskesmas' => $this->puskesmas($request), 'token' => $token]);
    }

    public function cek(AnjunganCekRequest $request, string $token): RedirectResponse
    {
        $nomor = $request->validated('nomor');
        $cocok = Pasien::where('arsip', false)->where(strlen($nomor) === 16 ? 'nik' : 'no_bpjs', $nomor)->limit(2)->get();

        // Nomor ganda tidak ditebak; diselesaikan petugas loket.
        if ($cocok->count() !== 1) {
            throw ValidationException::withMessages(['nomor' => 'Data tidak ditemukan. Silakan mendaftar di loket.']);
        }

        $request->session()->put(self::SESI, ['token' => $token, 'pasien_id' => $cocok->first()->getKey(), 'sampai' => now()->addMinutes(self::MENIT)->timestamp]);

        return redirect()->route('anjungan.pilih', $token);
    }

    public function pilih(Request $request, string $token): View|RedirectResponse
    {
        if (! $pasien = $this->pasien($request, $token)) {
            return $this->ulang($token);
        }

        $antrean = $this->antreanHariIni($request, $pasien);

        return view('anjungan.pilih', [
            'puskesmas' => $this->puskesmas($request),
            'token' => $token,
            'nama' => $pasien->nama,
            'bisaBpjs' => preg_match('/^\d{13}$/', (string) $pasien->getAttribute('no_bpjs')) === 1,
            'jaminan' => $pasien->getAttribute('jaminan'),
            'online' => $antrean->where('tahap', TahapKunjungan::Online),
            'aktif' => $antrean->where('tahap', '!=', TahapKunjungan::Online),
            'poli' => $this->poli($request, $antrean),
        ]);
    }

    public function ambil(AnjunganAmbilRequest $request, string $token): RedirectResponse
    {
        if (! $pasien = $this->pasien($request, $token)) {
            return $this->ulang($token);
        }

        $poli = $this->poli($request, $this->antreanHariIni($request, $pasien))->firstWhere('id', $request->validated('poli_id'));
        if ($poli === null || ! $poli['buka']) {
            throw ValidationException::withMessages(['poli_id' => 'Poli ini sedang tidak menerima antrean. Pilih poli lain.']);
        }

        $jaminan = $request->validated('jaminan');
        if ($jaminan === 'BPJS' && preg_match('/^\d{13}$/', (string) $pasien->getAttribute('no_bpjs')) !== 1) {
            throw ValidationException::withMessages(['jaminan' => 'Nomor kartu BPJS belum tercatat. Silakan ke loket.']);
        }

        $registrasi = Registrasi::daftarkan(
            $pasien,
            $this->sekarang($request)->toDateString(),
            ['jaminan' => $jaminan],
            [['poli_id' => $poli['id']]],
            sumber: 'Anjungan',
        );

        return $this->keTiket($request, $token, $registrasi->antrean->modelKeys());
    }

    /** Check-in antrean online (misalnya dari Mobile JKN) untuk hari ini. */
    public function checkin(Request $request, string $token): RedirectResponse
    {
        if (! $pasien = $this->pasien($request, $token)) {
            return $this->ulang($token);
        }

        $ids = DB::transaction(function () use ($request, $pasien): array {
            $online = Kunjungan::lockForUpdate()->where('pasien_id', $pasien->getKey())->where('tanggal', $this->sekarang($request)->toDateString())
                ->where('tahap', TahapKunjungan::Online)->get();

            foreach ($online as $k) {
                $k->update(['tahap' => TahapKunjungan::Terdaftar]);
                AuditLog::catat('ubah', 'Kunjungan', (string) $k->getKey(), detail: ['tahap' => TahapKunjungan::Terdaftar->value, 'sumber' => 'Anjungan']);
                KirimPcareJob::jadwalkan($k);
            }

            return $online->modelKeys();
        });

        return $ids ? $this->keTiket($request, $token, $ids) : redirect()->route('anjungan.pilih', $token);
    }

    /** Cetak ulang nomor yang sudah dimiliki hari ini, misalnya bila kertas habis. */
    public function cetakUlang(Request $request, string $token): RedirectResponse
    {
        if (! $pasien = $this->pasien($request, $token)) {
            return $this->ulang($token);
        }

        $ids = $this->antreanHariIni($request, $pasien)->where('tahap', '!=', TahapKunjungan::Online)->modelKeys();

        return $ids ? $this->keTiket($request, $token, $ids) : redirect()->route('anjungan.pilih', $token);
    }

    public function tiket(Request $request, string $token): View|RedirectResponse
    {
        $sesi = $request->session()->get(self::SESI);
        if (($sesi['token'] ?? null) !== $token || empty($sesi['tiket']) || $sesi['sampai'] < now()->timestamp) {
            return $this->ulang($token);
        }

        $antrean = Kunjungan::with('poli', 'pasien', 'registrasi')->whereKey($sesi['tiket'])->orderBy('no_antrean')->get();

        return view('anjungan.tiket', [
            'puskesmas' => $this->puskesmas($request),
            'token' => $token,
            'antrean' => $antrean,
            'nama' => $antrean->firstOrFail()->pasien->nama,
            'sekarang' => $this->sekarang($request),
            'didepan' => $antrean->mapWithKeys(fn (Kunjungan $k) => [$k->getKey() => Kunjungan::where('poli_id', $k->getAttribute('poli_id'))->where('tanggal', $k->tanggal->toDateString())
                ->where('no_antrean', '<', $k->no_antrean)
                ->whereIn('tahap', [TahapKunjungan::Terdaftar, TahapKunjungan::Asesmen, TahapKunjungan::Menunggu, TahapKunjungan::Dipanggil])->count()]),
        ]);
    }

    /** @param  array<int, mixed>  $ids */
    private function keTiket(Request $request, string $token, array $ids): RedirectResponse
    {
        $request->session()->put(self::SESI, ['token' => $token, 'tiket' => $ids, 'sampai' => now()->addMinutes(self::MENIT)->timestamp]);

        // Cetak otomatis hanya sekali; memuat ulang halaman tiket tidak mencetak lagi.
        return redirect()->route('anjungan.tiket', $token)->with('cetak', true);
    }

    private function ulang(string $token): RedirectResponse
    {
        return redirect()->route('anjungan', $token);
    }

    private function puskesmas(Request $request): Puskesmas
    {
        return $request->attributes->get('puskesmas');
    }

    private function sekarang(Request $request): Carbon
    {
        return now($this->puskesmas($request)->zona_waktu);
    }

    private function pasien(Request $request, string $token): ?Pasien
    {
        $sesi = $request->session()->get(self::SESI);

        return ($sesi['token'] ?? null) === $token && isset($sesi['pasien_id']) && $sesi['sampai'] >= now()->timestamp
            ? Pasien::where('arsip', false)->find($sesi['pasien_id'])
            : null;
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Kunjungan> */
    private function antreanHariIni(Request $request, Pasien $pasien): \Illuminate\Database\Eloquent\Collection
    {
        return Kunjungan::with('poli')->where('pasien_id', $pasien->getKey())->where('tanggal', $this->sekarang($request)->toDateString())
            ->whereNotIn('tahap', self::BERAKHIR)->orderBy('no_antrean')->get();
    }

    /**
     * Poli Sakit beserta status buka (Poli Sehat tidak bisa dipilih di anjungan). Poli berjadwal hanya buka bila hari ini masih ada jam praktik;
     * poli tanpa jadwal sama sekali selalu buka.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, Kunjungan>  $antrean
     * @return Collection<int, array{id: string, nama: string, buka: bool, keterangan: string}>
     */
    private function poli(Request $request, \Illuminate\Database\Eloquent\Collection $antrean): Collection
    {
        $sekarang = $this->sekarang($request);
        $jadwal = NakesJadwal::whereHas('nakes', fn ($w) => $w->where('arsip', false))->get()->groupBy('poli_id');

        return Poli::where('arsip', false)->where('jenis', 'Pelayanan')->where('jenis_poli', 'Poli Sakit')->orderBy('nama')->get()->toBase()->map(function (Poli $p) use ($antrean, $jadwal, $sekarang): array {
            $punya = $antrean->firstWhere('poli_id', $p->getKey());
            $buka = ! $jadwal->has($p->getKey()) || $jadwal[$p->getKey()]->contains(
                fn (NakesJadwal $j) => (int) $j->hari === $sekarang->dayOfWeekIso && substr((string) $j->selesai, 0, 5) >= $sekarang->format('H:i'));

            return [
                'id' => (string) $p->getKey(),
                'nama' => (string) $p->getAttribute('nama'),
                'buka' => $buka && ! $punya,
                'keterangan' => $punya ? "Nomor Anda: {$punya->no_antrean}" : ($buka ? '' : 'Tutup'),
            ];
        });
    }
}
