<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Mengakhiri sesi akun nonaktif dan sesi yang melewati batas mutlak. */
class PastikanSesiSah
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $mulai = $request->session()->get('masuk_pada');
            $kedaluwarsa = $mulai === null || now()->timestamp - $mulai > config('session.batas_jam') * 3600;

            if (! $user->aktif || $kedaluwarsa) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('peringatan', 'Sesi berakhir. Silakan masuk kembali.');
            }
        }

        return $next($request);
    }
}
