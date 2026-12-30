<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Bpjs\BpjsClient;
use App\Bpjs\BpjsException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use Illuminate\Http\RedirectResponse;

/** i-Care JKN: membuka riwayat pelayanan peserta di situs BPJS. Riwayatnya tidak disimpan di SIMPUS. */
class IcareController extends Controller
{
    public function __invoke(string $id): RedirectResponse
    {
        $kunjungan = Kunjungan::with(['pasien', 'nakes', 'pemeriksaan.pemberiLayanan'])->findOrFail($id);
        $kembali = redirect()->route('pemeriksaan.edit', $kunjungan->getKey());
        $noKartu = (string) $kunjungan->pasien->getAttribute('no_bpjs');

        if (preg_match('/^\d{13}$/', $noKartu) !== 1) {
            return $kembali->with('galat', 'Pasien belum punya nomor kartu BPJS 13 angka.');
        }

        try {
            // Akun dokter pemeriksa bila sudah diisi di data Tenaga Kesehatan; selain itu akun PCare faskes.
            $dokter = $kunjungan->pemeriksaan?->pemberiLayanan ?? $kunjungan->nakes;
            $bpjs = BpjsClient::buat();

            if ($dokter?->icare_username && $dokter->icare_password) {
                $bpjs = $bpjs->denganAkun($dokter->icare_username, $dokter->icare_password);
            }

            $tautan = $bpjs->riwayatIcare($noKartu);
        } catch (BpjsException $e) {
            return $kembali->with('galat', $e->getMessage());
        }

        // Melihat riwayat medis selalu tercatat; tautannya sendiri tidak disimpan.
        AuditLog::catat('lihat', 'Riwayat i-Care', (string) $kunjungan->getKey());

        return redirect()->away($tautan);
    }
}
