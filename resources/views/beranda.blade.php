<x-layouts.app title="Beranda — Menu Aplikasi">
    <div class="min-h-screen bg-linear-160 from-utama to-utama-tua text-white" x-data="{ cari: '' }">
        <x-nav />
        <main class="mx-auto flex max-w-[960px] flex-col gap-9 px-6 pt-9 pb-14">
            <input type="search" x-model="cari" placeholder="Cari aplikasi…" aria-label="Cari aplikasi"
                class="mx-auto min-h-12 w-full max-w-[420px] rounded-3xl border border-white/30 bg-white/15 px-4 text-white placeholder:text-white/70">
            <div class="grid grid-cols-[repeat(auto-fill,minmax(130px,1fr))] justify-items-center gap-x-3 gap-y-5">
                @foreach (auth()->user()->peran->modul() as $modul)
                    <a href="{{ $modul === \App\Enums\Modul::Log ? route('log') : route('modul.'.$modul->value) }}"
                        class="flex flex-col items-center gap-2.5 px-1 py-3 text-white hover:text-white"
                        x-show="@js(Str::lower($modul->label())).includes(cari.trim().toLowerCase())">
                        <x-ikon-modul :modul="$modul" />
                        <span class="text-center font-medium">{{ $modul->label() }}</span>
                    </a>
                @endforeach
            </div>
            <p class="text-center text-[13px] text-white/80">
                {{ now(auth()->user()->puskesmas->zona_waktu)->translatedFormat('l, j F Y') }} · aplikasi yang tampil mengikuti peran pengguna
            </p>
        </main>
    </div>
</x-layouts.app>
