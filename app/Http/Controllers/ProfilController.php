<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfilRequest;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Pengguna yang sedang masuk mengubah email dan password miliknya sendiri. */
class ProfilController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profil', ['user' => $request->user()]);
    }

    public function update(ProfilRequest $request): RedirectResponse
    {
        $user = $request->user();
        $emailBerubah = $request->validated('email') !== $user->email;
        $passwordBerubah = filled($request->validated('password'));

        DB::transaction(function () use ($request, $user, $passwordBerubah) {
            $user->email = $request->validated('email');
            $passwordBerubah && $user->password = $request->validated('password');
            $user->save();
            // Hanya jenis perubahannya yang dicatat, tidak pernah isinya.
            AuditLog::catat('ubah', 'Pengguna', $user->username, detail: ['aksi' => 'profil sendiri', 'email' => $request->validated('email') !== $user->getOriginal('email'), 'password' => $passwordBerubah]);
        });

        if ($passwordBerubah) {
            // Id sesi diganti agar sesi lama yang mungkin bocor tidak bisa dipakai lagi.
            $request->session()->regenerate();
        }

        return redirect()->route('profil')->with('status', match (true) {
            $emailBerubah && $passwordBerubah => 'Email dan password diperbarui.',
            $passwordBerubah => 'Password diperbarui.',
            $emailBerubah => 'Email diperbarui.',
            default => 'Tidak ada perubahan.',
        });
    }
}
