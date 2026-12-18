<?php

namespace App\Http\Controllers\Master;

use App\Bpjs\BpjsClient;
use App\Bpjs\BpjsException;
use App\Http\Controllers\Controller;
use App\Http\Requests\IntegrasiRequest;
use App\Models\AuditLog;
use App\Models\Integrasi;
use App\SatuSehat\UjiKoneksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Pengaturan integrasi BPJS dan SatuSehat. */
class IntegrasiController extends Controller
{
    public function edit(string $jenis): View
    {
        return view('konfigurasi.integrasi', ['jenis' => $jenis, 'spec' => Integrasi::SPEC[$jenis], 'integrasi' => Integrasi::untuk($jenis)]);
    }

    public function update(IntegrasiRequest $request, string $jenis): RedirectResponse
    {
        $integrasi = Integrasi::untuk($jenis);
        $baru = $request->rahasiaBaru();

        DB::transaction(function () use ($request, $integrasi, $baru, $jenis) {
            $integrasi->fill([
                'pengaturan' => $request->safe()->only('status', 'environment', Integrasi::SPEC[$jenis]['id'][0], ...array_keys(Integrasi::SPEC[$jenis]['tambahan'] ?? [])),
                'rahasia' => [...($integrasi->rahasia ?? []), ...$baru],
            ])->save();
            // Hanya NAMA rahasia yang berubah; nilainya tidak pernah masuk log.
            AuditLog::catat('ubah', 'Integrasi '.Integrasi::SPEC[$jenis]['nama'], detail: ['rahasia_diubah' => array_keys($baru)]);
        });

        return back()->with('status', 'Pengaturan berhasil disimpan.');
    }

    public function tampilkan(string $jenis, string $nama): JsonResponse
    {
        abort_unless(isset(Integrasi::SPEC[$jenis]['rahasia'][$nama]), 404);
        $nilai = Integrasi::untuk($jenis)->rahasia[$nama] ?? null;
        abort_if($nilai === null, 404);
        AuditLog::catat('lihat', 'Integrasi '.Integrasi::SPEC[$jenis]['nama'], detail: ['rahasia' => $nama]);

        return response()->json(['nilai' => $nilai])->header('Cache-Control', 'no-store');
    }

    public function uji(string $jenis): JsonResponse
    {
        $integrasi = Integrasi::untuk($jenis);

        if (! $integrasi->exists) {
            return response()->json(['message' => 'Pengaturan belum diisi. Lengkapi lalu klik Simpan Pengaturan.'], 422);
        }

        [$kunci, $label] = Integrasi::SPEC[$jenis]['id'];
        $judul = 'Hasil Uji Koneksi '.Integrasi::SPEC[$jenis]['nama']." ({$integrasi->pengaturan['environment']}"
            .(($integrasi->pengaturan[$kunci] ?? '') !== '' ? " · {$label} {$integrasi->pengaturan[$kunci]}" : '').')';

        return response()->json(['judul' => $judul, 'langkah' => $jenis === 'bpjs' ? $this->ujiBpjs() : UjiKoneksi::jalankan($integrasi)]);
    }

    /** @return list<array{nama: string, ok: bool, kode: int, pesan: string, ms: int}> */
    private function ujiBpjs(): array
    {
        $client = BpjsClient::buat(harusAktif: false);
        $hasil = [];

        foreach (['PCare FKTP' => ['pcare', 'poli/fktp/0/1'], 'Antrol FKTP' => ['antrol', 'ref/poli/tanggal/'.now()->toDateString()]] as $nama => [$layanan, $path]) {
            $mulai = microtime(true);

            try {
                $r = $client->panggil($layanan, $path);
            } catch (BpjsException $e) {
                $r = ['ok' => false, 'kode' => 0, 'pesan' => $e->getMessage()];
            }

            $hasil[] = ['nama' => $nama, 'ok' => $r['ok'], 'kode' => $r['kode'], 'pesan' => $r['pesan'], 'ms' => (int) ((microtime(true) - $mulai) * 1000)];
        }

        return $hasil;
    }
}
