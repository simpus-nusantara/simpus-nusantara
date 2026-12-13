<x-layouts.tamu title="Masuk — SIMPUS Nusantara">
    <div>
        <h1 class="m-0 text-[28px] font-bold">Masuk</h1>
        <div class="muted mt-1">Masuk dengan email dan password dari Admin Puskesmas.</div>
    </div>
    @if (session('status'))
        <div class="alert b" role="status">{{ session('status') }}</div>
    @endif
    @if (session('peringatan'))
        <div class="alert o" role="status">{{ session('peringatan') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert r" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('login') }}" class="flex flex-col gap-4" x-data="{ lihat: false }">
        @csrf
        <label>
            <div class="lbl">Email</div>
            <input class="inp" type="email" name="email" value="{{ old('email') }}" placeholder="Masukkan email, mis. nama@puskesmas.go.id" autocomplete="username" required autofocus>
        </label>
        <div>
            <div class="flex items-baseline justify-between">
                <label class="lbl" for="password">Password</label>
                <a class="lg-link" href="{{ route('lupa-password') }}">Lupa password?</a>
            </div>
            <div class="relative">
                <input class="inp pr-24" id="password" :type="lihat ? 'text' : 'password'" type="password" name="password" placeholder="Masukkan password" autocomplete="current-password" required>
                <button type="button" class="lg-eye" @click="lihat = !lihat" x-text="lihat ? 'Sembunyikan' : 'Tampilkan'">Tampilkan</button>
            </div>
        </div>
        <x-button type="submit" variant="primary" class="min-h-12 w-full justify-center"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i> Masuk</x-button>
    </form>
    @env('local')
        <div class="alert b text-[13px]"><span><b>Akun demo (hanya local):</b> admin@simpus.test / admin123 · rina.k, loket1, sari.b, lab1, dian.a, kasir1, kepala1 (@simpus.test) / simpus123</span></div>
    @endenv
</x-layouts.tamu>
