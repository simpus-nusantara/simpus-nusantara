@props(['modul'])
@php
    use App\Enums\Modul;
    [$warna, $isi] = match ($modul) {
        Modul::Pendaftaran => ['from-[#017E84] to-[#00A3A8]', '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6"/><path d="M18 8v6M15 11h6"/>'],
        Modul::Antrean => ['from-[#2A6FB8] to-[#4B93DB]', '<rect x="3" y="4" width="5" height="16" rx="1"/><rect x="10" y="4" width="5" height="10" rx="1"/><rect x="17" y="4" width="4" height="13" rx="1"/>'],
        Modul::Pemeriksaan => ['from-[#8A4FB0] to-[#B070D8]', '<path d="M6 3v6a4 4 0 0 0 8 0V3"/><path d="M10 13v3a4 4 0 0 0 8 0v-2"/><circle cx="18" cy="12" r="2"/>'],
        Modul::Lab => ['from-[#C2570C] to-[#EE8030]', '<path d="M9 3h6M10 3v6l-5 9a2 2 0 0 0 2 3h10a2 2 0 0 0 2-3l-5-9V3"/><path d="M8 15h8"/>'],
        Modul::Farmasi => ['from-[#B83280] to-[#E0629F]', '<rect x="3" y="9" width="18" height="6" rx="3" transform="rotate(-35 12 12)"/><path d="M9 7.5l7 9"/>'],
        Modul::Kasir => ['from-[#B8860B] to-[#E0A82B]', '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>'],
        Modul::Laporan => ['from-[#3B4A5A] to-[#5E7188]', '<path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/>'],
        Modul::Display => ['from-[#4F46E5] to-[#7C7AF0]', '<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>'],
        Modul::Konfigurasi => ['from-[#6B7785] to-[#929FAE]', '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/>'],
        Modul::Log => ['from-[#9B1C12] to-[#C2463B]', '<path d="M6 3h9l4 4v14H6z"/><path d="M9 12h7M9 16h7"/>'],
    };
@endphp
<span class="flex size-20 items-center justify-center rounded-2xl bg-linear-145 shadow-lg {{ $warna }}">
    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.7" aria-hidden="true">{!! $isi !!}</svg>
</span>
