<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Captcha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LoginController extends Controller
{
    private const MAKS_GAGAL = 5;

    private const MENIT_KUNCI = 15;

    public function create(): View
    {
        return view('auth.login');
    }

    public function captcha(): Response
    {
        Captcha::baru();

        return response(Captcha::gambar(), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store, max-age=0']);
    }

    public function store(Request $request): RedirectResponse
    {
        // Captcha dicek lebih dulu: tebakan password tanpa captcha tidak menambah hitungan gagal akun.
        if (! Captcha::cocok($request->input('captcha'))) {
            Captcha::baru();

            return back()->withInput($request->only('email'))->withErrors(['captcha' => 'Hasil penjumlahan salah. Coba lagi.']);
        }

        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:200'],
        ], [
            'required' => 'Email dan password wajib diisi.',
            'email' => 'Format email tidak valid.',
        ]);

        // Baris pengguna dikunci agar percobaan bersamaan tidak lolos dari hitungan gagal.
        [$user, $galat] = DB::transaction(function () use ($data): array {
            $email = Str::lower(trim($data['email']));
            $user = User::where('email', $email)->lockForUpdate()->first();

            if (! $user) {
                // Samakan lama proses, agar email yang ada tidak bisa ditebak dari waktunya.
                Hash::make($data['password']);
                AuditLog::catat('login_gagal', 'Sesi', detail: ['email' => $email]);

                return [null, $this->galatSalah()];
            }

            if ($user->terkunci_sampai?->isFuture()) {
                AuditLog::catat('login_gagal', 'Sesi', $user->username, $user, ['alasan' => 'akun terkunci']);

                return [null, $this->galatTerkunci((int) ceil(now()->diffInSeconds($user->terkunci_sampai) / 60))];
            }

            if (! Hash::check($data['password'], $user->password) || ! $user->aktif) {
                // Kunci lama yang sudah lewat mengulang hitungan dari awal.
                $gagal = $user->terkunci_sampai ? 1 : $user->gagal_login + 1;
                $kunci = $gagal >= self::MAKS_GAGAL;
                $user->forceFill([
                    'gagal_login' => $gagal,
                    'terkunci_sampai' => $kunci ? now()->addMinutes(self::MENIT_KUNCI) : null,
                ])->save();
                AuditLog::catat($kunci ? 'akun_terkunci' : 'login_gagal', 'Sesi', $user->username, $user, ['percobaan_gagal' => $gagal]);

                return [null, $kunci ? $this->galatTerkunci(self::MENIT_KUNCI) : $this->galatSalah()];
            }

            $user->forceFill(['gagal_login' => 0, 'terkunci_sampai' => null, 'login_terakhir' => now()])->save();
            AuditLog::catat('login', 'Sesi', $user->username, $user);

            return [$user, null];
        });

        if (! $user) {
            Captcha::baru();

            return back()->withInput($request->only('email'))->withErrors(['email' => $galat]);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('masuk_pada', now()->timestamp);

        return redirect()->intended(route('beranda'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        AuditLog::catat('logout', 'Sesi', $request->user()?->username);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Anda telah keluar dengan aman.');
    }

    private function galatSalah(): string
    {
        return 'Email atau password salah.';
    }

    private function galatTerkunci(int $menit): string
    {
        return "Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi dalam {$menit} menit atau hubungi Admin Puskesmas.";
    }
}
