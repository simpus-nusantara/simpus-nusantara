<x-layouts.app title="Layar Antrean — {{ $puskesmas->nama }}">
    <div class="min-h-screen bg-[#1E121B] text-white" x-data="layar(@js(route('layar.data', $token)), @js($reverb))">
        <header class="flex items-center justify-between bg-utama px-8 py-5">
            <div><h1 class="m-0 text-[28px] font-bold">{{ $puskesmas->nama }}</h1><div class="text-white/85">Layar Informasi Antrean Pelayanan</div></div>
            <div class="text-right">
                <div class="font-mono text-[32px] font-bold" x-text="jam"></div>
                <div class="text-white/85">{{ now($puskesmas->zona_waktu)->translatedFormat('l, j F Y') }}</div>
            </div>
        </header>
        <div x-show="putus" x-cloak class="alert o mx-8 mt-4">Koneksi terputus. Mencoba lagi…</div>
        <div x-show="suaraDiLayar && !suaraAktif" x-cloak class="mx-8 mt-4 flex justify-center">
            <button type="button" class="btn p" @click="aktifkanSuara()"><i class="fa-solid fa-volume-high" aria-hidden="true"></i> Aktifkan Suara</button>
        </div>
        <main class="flex flex-col items-start gap-6 p-8 lg:flex-row">
            <section class="w-full rounded-2xl border-2 bg-white/5 p-8 text-center lg:w-[43%]" :class="aktif ? 'border-[#FFD166] animate-pulse' : 'border-[#9A6A8C]'" aria-live="polite">
                <div class="text-lg tracking-widest text-[#BFE0CB] uppercase">Sedang Dipanggil</div>
                <div class="text-[110px] leading-tight font-bold text-[#FFD166]" x-text="utama?.nomor ?? '—'">—</div>
                <div class="mb-2 text-[40px] leading-tight font-bold break-words" x-show="utama" x-text="utama?.nama"></div>
                <div class="text-2xl font-bold" x-text="utama ? utama.poli : 'Menunggu panggilan berikutnya'"></div>
            </section>
            <section class="grid w-full flex-1 grid-cols-[repeat(auto-fill,minmax(200px,1fr))] gap-4">
                <template x-for="p in poli" :key="p.nama">
                    <div class="rounded-xl border border-white/15 bg-white/5 p-5">
                        <div class="font-semibold text-[#BFE0CB]" x-text="p.nama"></div>
                        <div class="my-2 text-4xl font-bold" x-text="p.sedang ?? '—'"></div>
                        <div class="text-[13px] text-white/70">Menunggu: <b x-text="p.menunggu"></b> pasien</div>
                    </div>
                </template>
            </section>
        </main>
    </div>
</x-layouts.app>
