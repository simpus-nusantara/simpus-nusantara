<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfilDokterRequest;
use App\Models\AuditLog;
use App\Models\Integrasi;
use App\Models\Nakes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Data tenaga kesehatan milik dokter yang sedang masuk. Profesi dan kode BPJS tetap diatur Admin. */
class ProfilDokterController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profil-dokter', ['user' => $request->user(), 'nakes' => Nakes::milik($request->user())]);
    }

    public function update(ProfilDokterRequest $request): RedirectResponse
    {
        $nakes = Nakes::milik($request->user()) ?? abort(404);
        $isian = $request->validated();

        if (in_array((string) ($isian['icare_password'] ?? ''), ['', Integrasi::MASK], true)) {
            unset($isian['icare_password']);
        }
        if (($isian['icare_username'] ?? null) === null) {
            $isian['icare_password'] = null;
        }

        DB::transaction(function () use ($request, $nakes, $isian) {
            $nakes->update($isian);
            $request->user()->update(['nama' => $isian['nama']]);
            AuditLog::catat('ubah', 'Tenaga Kesehatan', (string) $nakes->getKey(), detail: ['aksi' => 'profil sendiri']);
        });

        return redirect()->route('profil-dokter')->with('status', 'Profil dokter tersimpan.');
    }

    public function sandi(Request $request): JsonResponse
    {
        $nakes = Nakes::milik($request->user()) ?? abort(404);
        abort_if($nakes->icare_password === null, 404);
        AuditLog::catat('lihat', 'Tenaga Kesehatan', (string) $nakes->getKey(), detail: ['rahasia' => 'icare_password']);

        return response()->json(['nilai' => $nakes->icare_password])->header('Cache-Control', 'no-store');
    }
}
