@props(['title'])
<x-layouts.app :title="$title">
    <div class="flex min-h-screen">
        <div class="lg-brand max-md:!hidden">
            <div>
                <div class="lg-logo"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" aria-hidden="true"><path d="M3 21V8l9-5 9 5v13"/><path d="M12 10v6M9 13h6"/></svg></div>
                <div class="mt-5 text-[34px] leading-tight font-bold">SIMPUS<br>Nusantara</div>
                <div class="mt-3.5 max-w-[360px] text-base leading-normal opacity-90">Sistem informasi puskesmas terpadu: pendaftaran, rekam medis elektronik, farmasi, kasir, dan pelaporan wajib dalam satu aplikasi.</div>
            </div>
            <div class="flex flex-col gap-3.5">
                <div class="lg-pt"><span>&#10003;</span>Rekam medis elektronik per kunjungan</div>
                <div class="lg-pt"><span>&#10003;</span>Alur antrean dari pendaftaran sampai kasir</div>
                <div class="lg-pt"><span>&#10003;</span>Pelaporan sesuai Permenkes 31/2019 (SIP)</div>
            </div>
            <div class="text-[12.5px] opacity-70">Dalam pengembangan</div>
        </div>
        <main class="flex flex-1 items-center justify-center px-6 py-8">
            <div class="flex w-full max-w-[420px] flex-col gap-4">{{ $slot }}</div>
        </main>
    </div>
</x-layouts.app>
