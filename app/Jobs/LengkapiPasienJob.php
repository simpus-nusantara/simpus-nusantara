<?php

namespace App\Jobs;

use App\Bpjs\BpjsClient;
use App\Bpjs\BpjsException;
use App\Models\AuditLog;
use App\Models\Integrasi;
use App\Models\Pasien;
use App\Models\Wilayah;
use App\SatuSehat\Pasien as SatuSehatPasien;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

/**
 * Melengkapi data pasien baru dari Mobile JKN dengan data BPJS (PCare) dan SatuSehat.
 *
 * Hanya kolom yang masih kosong yang diisi. Dijalankan di antrean kerja supaya balasan ke Mobile JKN
 * tidak menunggu kedua layanan itu; sumber yang sedang tidak bisa dihubungi dicoba lagi.
 */
class LengkapiPasienJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public string $puskesmasId, public string $pasienId) {}

    public function handle(): void
    {
        Context::add('puskesmas_id', $this->puskesmasId);

        $pasien = Pasien::where('arsip', false)->find($this->pasienId);
        if ($pasien === null) {
            return;
        }

        [$bpjs, $ulangBpjs] = $this->dariBpjs($pasien);
        [$satusehat, $ulangSatusehat] = $this->dariSatuSehat($pasien);

        // Bila kedua sumber punya nilai untuk kolom yang sama, BPJS yang dipakai.
        $isi = array_filter($bpjs + $satusehat, fn (string $nilai, string $kolom) => $nilai !== '' && blank($pasien->getAttribute($kolom)), ARRAY_FILTER_USE_BOTH);

        if ($isi !== []) {
            DB::transaction(function () use ($pasien, $isi) {
                $pasien->update($isi);
                AuditLog::catat('ubah', 'Pasien', (string) $pasien->getKey(), detail: ['dilengkapi_otomatis' => array_keys($isi)]);
            });
        }

        if ($ulangBpjs || $ulangSatusehat) {
            $this->release(120);
        }
    }

    /** @return array{0: array<string, string>, 1: bool} kolom temuan, dan apakah perlu dicoba lagi */
    private function dariBpjs(Pasien $pasien): array
    {
        try {
            $client = BpjsClient::buat();
        } catch (BpjsException) {
            return [[], false];
        }

        if (! $client->siap('pcare')) {
            return [[], false];
        }

        $nik = (string) $pasien->getAttribute('nik');
        $kartu = (string) $pasien->getAttribute('no_bpjs');

        try {
            $hasil = $client->panggil('pcare', $nik !== '' ? "peserta/nik/{$nik}" : "peserta/{$kartu}");
        } catch (BpjsException) {
            return [[], true];
        }

        $x = $hasil['isi'];
        // Data hanya dipakai bila benar milik orang yang sama.
        if (! $hasil['ok'] || ! is_array($x) || ($kartu !== '' && ($x['noKartu'] ?? '') !== $kartu)) {
            return [[], $hasil['kode'] >= 500];
        }

        $gol = strtoupper(trim((string) ($x['golDarah'] ?? '')));
        // "0" dari BPJS bisa berarti O atau belum diketahui. Tanpa petugas yang memeriksa, golongan darah tidak ditebak.

        return [[
            'gol_darah' => in_array($gol, ['A', 'B', 'AB', 'O'], true) ? $gol : '',
            'telepon' => mb_substr(trim((string) ($x['noHP'] ?? '')), 0, 30),
        ], false];
    }

    /** @return array{0: array<string, string>, 1: bool} */
    private function dariSatuSehat(Pasien $pasien): array
    {
        $integrasi = Integrasi::untuk('satusehat');
        $nik = (string) $pasien->getAttribute('nik');

        if (! $integrasi->exists || ($integrasi->pengaturan['status'] ?? '') !== 'Aktif' || $nik === '') {
            return [[], false];
        }

        $hasil = SatuSehatPasien::cari($integrasi, [
            'nik' => $nik,
            'nama' => $pasien->getAttribute('nama'),
            'tgl_lahir' => $pasien->tgl_lahir->toDateString(),
            'jk' => $pasien->getAttribute('jk'),
        ]);

        if (isset($hasil['galat'])) {
            return [[], true];
        }

        if (count($hasil['pasien'] ?? []) !== 1) {
            return [[], false];
        }

        $x = $hasil['pasien'][0];
        $desa = $x['desa'];

        return [[
            'ihs' => $x['ihs'],
            'telepon' => mb_substr($x['telepon'], 0, 30),
            'alamat' => mb_substr($x['alamat'], 0, 255),
            // "000" dari SatuSehat berarti tidak diisi.
            'rt' => $x['rt'] === '000' ? '' : mb_substr($x['rt'], 0, 3),
            'rw' => $x['rw'] === '000' ? '' : mb_substr($x['rw'], 0, 3),
            // Kode desa hanya dipakai bila ada di tabel wilayah lengkap sampai provinsi.
            'wilayah_kode' => preg_match('/^\d{10}$/', $desa) === 1 && count(Wilayah::rantai($desa)) === 4 ? $desa : '',
        ], false];
    }
}
