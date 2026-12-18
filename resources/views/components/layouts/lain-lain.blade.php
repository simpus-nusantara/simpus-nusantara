@props(['title', 'halaman'])
<x-layouts.konfigurasi :title="$title">
    <div class="cp">
        <span class="crumb">Lain-lain / <b>{{ $halaman }}</b></span>
    </div>
    <div class="flex flex-col md:flex-row">
        <aside class="flex shrink-0 flex-col border-r border-[#D9DFE5] bg-white py-3 md:min-h-[calc(100vh-125px)] md:w-[300px]">
            @foreach ([
                ['Log Aktivitas', 'fa-clock-rotate-left', route('log'), request()->routeIs('log')],
                ['Audit Trail', 'fa-trash-can-arrow-up', route('audit'), request()->routeIs('audit')],
            ] as [$label, $ikon, $url, $aktif])
                <a href="{{ $url }}"
                    class="flex min-h-9 items-center gap-3 border-0 border-l-3 border-solid px-5 py-2 text-sm uppercase no-underline {{ $aktif ? 'border-utama bg-[#F1F9F4] font-semibold text-utama' : 'border-transparent text-inherit' }}">
                    <i class="fa-solid {{ $ikon }} w-4" aria-hidden="true"></i> {{ $label }}
                </a>
            @endforeach
        </aside>
        <div class="min-w-0 flex-1">{{ $slot }}</div>
    </div>
</x-layouts.konfigurasi>
