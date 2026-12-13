<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Belum ada pengiriman email: permintaan hanya dicatat agar Admin Puskesmas menindaklanjuti. */
class LupaPasswordController extends Controller
{
    public function create(): View
    {
        return view('auth.lupa-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']], ['required' => 'Isi email terlebih dahulu.', 'email' => 'Format email tidak valid.']);
        $email = Str::lower(trim($data['email']));
        $user = User::where('email', $email)->first();
        AuditLog::catat('minta_reset_password', 'Pengguna', $user->username ?? $email, $user);

        // Pesan selalu sama, ada atau tidak emailnya.
        return redirect()->route('login')->with('status', 'Permintaan dicatat. Hubungi Admin Puskesmas untuk mengatur ulang password.');
    }
}
