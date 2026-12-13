<x-layouts.app title="Layar Antrean">
    <x-nav judul="Layar Antrean" />
    <main class="mx-auto flex max-w-[760px] flex-col gap-3 px-6 py-6">
        <x-pesan />
        <div class="sheet flex flex-col gap-3 p-6">
            <div>Buka tautan ini di TV ruang tunggu. Tidak perlu login, dan hanya nomor antrean yang tampil.</div>
            <input class="inp" readonly value="{{ $tautan }}" aria-label="Tautan layar antrean" onfocus="this.select()">
            <div class="flex gap-2">
                <a class="btn p" href="{{ $tautan }}" target="_blank" rel="noopener"><i class="fa-solid fa-tv" aria-hidden="true"></i> Buka layar</a>
                <form method="POST" action="{{ route('layar.ganti') }}" onsubmit="return confirm('Tautan lama akan berhenti berfungsi. Lanjutkan?')">
                    @csrf
                    <x-button type="submit">Buat tautan baru</x-button>
                </form>
            </div>
        </div>
    </main>
</x-layouts.app>
