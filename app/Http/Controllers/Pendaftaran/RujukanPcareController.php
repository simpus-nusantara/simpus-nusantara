<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Bpjs\BpjsClient;
use App\Bpjs\BpjsException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\Wilayah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Referensi rujukan vertikal PCare (spesialis, subspesialis, sarana, faskes rujukan) untuk form pemeriksaan. */
class RujukanPcareController extends Controller
{
    /** Surat rujukan (vertikal atau horizontal) untuk dicetak, dari data pemeriksaan yang tersimpan. */
    public function surat(Request $request, string $id): View|RedirectResponse
    {
        $kunjungan = Kunjungan::with('pasien', 'poli', 'nakes', 'registrasi.asesmen', 'pemeriksaan.pemberiLayanan')->findOrFail($id);
        $pemeriksaan = $kunjungan->pemeriksaan;

        if (! $pemeriksaan || ! in_array($pemeriksaan->status_pulang, ['Rujuk Vertikal', 'Rujuk Horizontal'], true)) {
            return redirect()->route('pemeriksaan.edit', $kunjungan->getKey())->with('galat', 'Surat rujukan hanya ada untuk status pulang Rujuk Vertikal atau Rujuk Horizontal yang sudah disimpan.');
        }

        $puskesmas = $request->user()->puskesmas;
        $pasien = $kunjungan->pasien;
        AuditLog::catat('cetak', 'Surat Rujukan', (string) $kunjungan->getKey(), detail: ['status_pulang' => $pemeriksaan->status_pulang]);

        return view('pemeriksaan.surat-rujukan', [
            'kunjungan' => $kunjungan,
            'pemeriksaan' => $pemeriksaan,
            'pasien' => $pasien,
            'asesmen' => $kunjungan->registrasi?->asesmen,
            'tujuan' => (array) $pemeriksaan->rujukan_pcare,
            'vertikal' => $pemeriksaan->status_pulang === 'Rujuk Vertikal',
            'dokter' => $pemeriksaan->pemberiLayanan?->nama ?? $kunjungan->nakes?->nama ?? '',
            'puskesmas' => $puskesmas,
            'wilayah' => Wilayah::lengkap($puskesmas->wilayah_kode),
            'kabupaten' => ($kode = Wilayah::rantai($puskesmas->wilayah_kode)[1] ?? null) ? (string) DB::table('wilayah')->where('kode', $kode)->value('nama') : '',
            'alamatPasien' => collect([$pasien->alamat, Wilayah::lengkap($pasien->wilayah_kode)])->filter()->implode(', '),
            'dicetak' => now($puskesmas->zona_waktu)->format('d M Y H:i'),
        ]);
    }

    public function spesialis(): JsonResponse
    {
        return $this->daftar('spesialis', fn (array $x) => ['kode' => (string) $x['kdSpesialis'], 'nama' => (string) $x['nmSpesialis']], 'nama');
    }

    public function subspesialis(string $kode): JsonResponse
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{1,10}$/', $kode) === 1, 404);

        return $this->daftar("spesialis/{$kode}/subspesialis", fn (array $x) => ['kode' => (string) $x['kdSubSpesialis'], 'nama' => (string) $x['nmSubSpesialis']], 'nama');
    }

    public function sarana(): JsonResponse
    {
        return $this->daftar('spesialis/sarana', fn (array $x) => ['kode' => (string) $x['kdSarana'], 'nama' => (string) $x['nmSarana']], 'nama');
    }

    /** Faskes (rumah sakit) tujuan rujukan spesialis, diurutkan dari yang terdekat. */
    public function faskes(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subspesialis' => ['required', 'regex:/^\d{1,6}$/'],
            'sarana' => ['nullable', 'regex:/^\d{1,6}$/'],
            'tgl' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], ['tgl.after_or_equal' => 'Tanggal rujuk tidak boleh sebelum hari ini.']);

        $tgl = date('d-m-Y', strtotime($data['tgl']));
        $sarana = $data['sarana'] ?? '' ?: '0';

        return $this->ambil("spesialis/rujuk/subspesialis/{$data['subspesialis']}/sarana/{$sarana}/tglEstRujuk/{$tgl}", fn (array $x) => [
            'kdppk' => (string) $x['kdppk'],
            'nama' => (string) $x['nmppk'],
            'alamat' => (string) ($x['alamatPpk'] ?? ''),
            'telp' => (string) ($x['telpPpk'] ?? ''),
            'kelas' => (string) ($x['kelas'] ?? ''),
            'wilayah' => (string) ($x['nmkc'] ?? ''),
            'jarak_km' => round((float) ($x['distance'] ?? 0) / 1000, 1),
            'jadwal' => (string) ($x['jadwal'] ?? ''),
            'kapasitas' => (int) ($x['kapasitas'] ?? 0),
            'jml_rujuk' => (int) ($x['jmlRujuk'] ?? 0),
            'persentase' => (int) ($x['persentase'] ?? 0),
        ], 'jarak_km');
    }

    /** Referensi yang jarang berubah disimpan sehari agar form tidak menunggu BPJS setiap dibuka. */
    private function daftar(string $path, callable $petakan, string $urut): JsonResponse
    {
        try {
            $env = BpjsClient::buat()->lingkungan();
            $hasil = Cache::remember("pcare-ref-{$env}-".md5($path), now()->addDay(), function () use ($path, $petakan, $urut): array {
                return $this->baca($path, $petakan, $urut);
            });
        } catch (BpjsException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($hasil);
    }

    private function ambil(string $path, callable $petakan, string $urut): JsonResponse
    {
        try {
            return response()->json($this->baca($path, $petakan, $urut));
        } catch (BpjsException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws BpjsException
     */
    private function baca(string $path, callable $petakan, string $urut): array
    {
        $h = BpjsClient::buat()->panggil('pcare', $path);

        // 204: BPJS tidak punya data untuk pilihan ini (mis. spesialis tanpa subspesialis).
        if ($h['kode'] === 204) {
            return [];
        }

        if (! $h['ok']) {
            throw new BpjsException("BPJS ({$h['kode']}): ".($h['pesan'] ?: 'permintaan ditolak.'));
        }

        $isi = is_array($h['isi']) ? ($h['isi']['list'] ?? $h['isi']) : [];
        $baris = array_map($petakan, array_values(array_filter($isi, is_array(...))));
        usort($baris, fn (array $a, array $b) => $a[$urut] <=> $b[$urut]);

        return $baris;
    }
}
