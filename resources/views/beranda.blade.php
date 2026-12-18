<x-layouts.app title="Beranda — Menu Aplikasi">
    <div class="flex min-h-screen flex-col bg-[#F1F9F4] text-[#1F2933]" x-data="{ cari: '' }">
        <x-nav />
        <main class="mx-auto flex w-full max-w-[960px] flex-1 flex-col gap-9 px-6 pt-9 pb-14">
            <input type="search" x-model="cari" placeholder="Cari aplikasi…" aria-label="Cari aplikasi"
                class="mx-auto min-h-12 w-full max-w-[420px] rounded-3xl border border-[#BFE0CB] bg-white px-4 text-[#1F2933] shadow-sm placeholder:text-[#6B7785] focus:border-utama">
            <div class="grid grid-cols-[repeat(auto-fill,minmax(130px,1fr))] justify-items-center gap-x-3 gap-y-5">
                @foreach (auth()->user()->peran->modul() as $modul)
                    <a href="{{ $modul === \App\Enums\Modul::Log ? route('log') : route('modul.'.$modul->value) }}"
                        class="flex flex-col items-center gap-2.5 px-1 py-3 text-[#1F2933] hover:text-utama"
                        x-show="@js(Str::lower($modul->label())).includes(cari.trim().toLowerCase())">
                        <x-ikon-modul :modul="$modul" />
                        <span class="text-center font-medium">{{ $modul->label() }}</span>
                    </a>
                @endforeach
            </div>
        </main>
        <footer class="px-6 py-5 text-center text-[13px] text-[#5B6670]">
                {{ now(auth()->user()->puskesmas->zona_waktu)->translatedFormat('l, j F Y') }} · aplikasi yang tampil mengikuti peran pengguna
            </footer>
    </div>
</x-layouts.app>
