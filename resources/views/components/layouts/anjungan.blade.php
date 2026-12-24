@props(['puskesmas'])
<x-layouts.app title="Anjungan Mandiri — {{ $puskesmas->nama }}">
    <div class="flex min-h-screen flex-col bg-[#F3F7F4] print:min-h-0 print:bg-white">
        <header class="bg-utama px-4 py-4 text-center text-white sm:py-6 print:hidden">
            <h1 class="m-0 text-[clamp(20px,4vw,32px)] font-bold">{{ $puskesmas->nama }}</h1>
            <div class="text-white/85">Anjungan Mandiri Pasien</div>
        </header>
        <main {{ $attributes->class('mx-auto flex w-full max-w-[860px] flex-1 flex-col gap-4 px-4 py-5 sm:px-6 print:p-0') }}>
            {{ $slot }}
        </main>
    </div>
</x-layouts.app>
