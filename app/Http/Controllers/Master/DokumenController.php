<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\DokumenRequest;
use App\Http\Requests\GambarKopRequest;
use App\Models\AuditLog;
use App\Support\KopSurat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pengaturan dokumen cetak: kop surat puskesmas. */
class DokumenController extends Controller
{
    public function edit(Request $request): View
    {
        return view('konfigurasi.dokumen', ['puskesmas' => $request->user()->puskesmas]);
    }

    public function update(DokumenRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $puskesmas = $request->user()->puskesmas;
            $puskesmas->forceFill(['kop_surat' => KopSurat::bersihkan($request->validated('kop_surat'))])->save();
            AuditLog::catat('ubah', 'Kop Surat', (string) $puskesmas->getKey());
        });

        return redirect()->route('dokumen.edit')->with('status', 'Kop surat tersimpan.');
    }

    /** Dipanggil editor saat gambar disisipkan. */
    public function unggah(GambarKopRequest $request): JsonResponse
    {
        $path = $request->file('upload')->store('kop/'.$request->user()->puskesmas_id, 'local');
        AuditLog::catat('buat', 'Gambar Kop Surat', basename($path));

        return response()->json(['url' => route('dokumen.gambar', basename($path), false)]);
    }

    /** Folder diambil dari puskesmas pengguna, jadi gambar puskesmas lain tidak terjangkau. */
    public function gambar(Request $request, string $nama): StreamedResponse
    {
        $path = 'kop/'.$request->user()->puskesmas_id.'/'.$nama;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }
}
