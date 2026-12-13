<x-layouts.tamu title="Atur ulang password">
    <div>
        <h1 class="m-0 text-[26px] font-bold">Atur ulang password</h1>
        <div class="muted mt-1">Permintaan Anda dicatat dan Admin Puskesmas akan mengatur ulang password Anda.</div>
    </div>
    @if ($errors->any())
        <div class="alert r" role="alert">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('lupa-password') }}" class="flex flex-col gap-4">
        @csrf
        <label>
            <div class="lbl">Email</div>
            <input class="inp" type="email" name="email" value="{{ old('email') }}" placeholder="Masukkan email, mis. nama@puskesmas.go.id" autocomplete="username" required autofocus>
        </label>
        <x-button type="submit" variant="primary" class="min-h-12 w-full justify-center">Kirim Permintaan</x-button>
        <a class="btn justify-center" href="{{ route('login') }}">‹ Kembali ke halaman masuk</a>
    </form>
</x-layouts.tamu>
