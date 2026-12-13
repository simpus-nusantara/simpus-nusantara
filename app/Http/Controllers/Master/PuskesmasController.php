<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\PuskesmasRequest;
use App\Models\AuditLog;
use App\Models\Wilayah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PuskesmasController extends Controller
{
    public function edit(Request $request): View
    {
        $puskesmas = $request->user()?->puskesmas;

        return view('konfigurasi.puskesmas', ['puskesmas' => $puskesmas, 'rantai' => Wilayah::rantai(old('wilayah_kode', $puskesmas?->wilayah_kode))]);
    }

    public function update(PuskesmasRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $puskesmas = $request->user()?->puskesmas;
            $puskesmas?->update($request->safe()->except('logo'));

            if ($file = $request->file('logo')) {
                $lama = $puskesmas?->logo;
                $puskesmas?->forceFill(['logo' => $file->store('logo', 'local')])->save();
                $lama && Storage::disk('local')->delete($lama);
            }

            AuditLog::catat('ubah', 'Puskesmas', $puskesmas?->id);
        });

        return redirect()->route('modul.konfigurasi')->with('status', 'Profil puskesmas tersimpan.');
    }

    public function logo(Request $request): StreamedResponse
    {
        $logo = $request->user()?->puskesmas->logo;
        abort_unless($logo && Storage::disk('local')->exists($logo), 404);

        return Storage::disk('local')->response($logo);
    }

    public function hapusLogo(Request $request): RedirectResponse
    {
        $puskesmas = $request->user()?->puskesmas;

        if ($puskesmas?->logo) {
            Storage::disk('local')->delete($puskesmas->logo);
            $puskesmas->forceFill(['logo' => null])->save();
            AuditLog::catat('ubah', 'Puskesmas', (string) $puskesmas->getKey(), detail: ['logo' => 'dihapus']);
        }

        return redirect()->route('modul.konfigurasi')->with('status', 'Logo dihapus.');
    }

    public function wilayah(Request $request): JsonResponse
    {
        $induk = $request->string('induk')->toString();

        return response()->json(DB::table('wilayah')
            ->when($induk === '', fn ($q) => $q->where('level', 1), fn ($q) => $q->where('induk', $induk))
            ->orderBy('nama')->get(['kode', 'nama']));
    }
}
