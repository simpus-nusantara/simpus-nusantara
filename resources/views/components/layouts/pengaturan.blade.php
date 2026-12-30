@props(['title'])
<x-layouts.konfigurasi :title="$title">
    <div x-data="{ cari: '' }">
        <div class="cp">
            <span class="crumb">Pengaturan / <b>{{ request()->routeIs('satusehat.*') ? 'Monitoring SatuSehat' : (request()->routeIs('bpjsmon.*') ? 'Monitoring PCare' : (request()->routeIs('dokumen.*') ? 'Pengaturan Dokumen' : (["bpjs" => "Pengaturan BPJS", "satusehat" => "Pengaturan SatuSehat"][request()->route("jenis")] ?? "Pengaturan Umum"))) }}</b></span>
            <div class="search !max-w-[360px]"><input class="sin" x-model="cari" placeholder="Cari pengaturan…" aria-label="Cari pengaturan"></div>
        </div>
        <div class="flex flex-col md:flex-row">
            <aside class="flex shrink-0 flex-col border-r border-[#D9DFE5] bg-white py-3 md:min-h-[calc(100vh-125px)] md:w-[300px]">
                @foreach ([
                    ['Pengaturan Umum', 'fa-sliders', route('modul.konfigurasi'), request()->routeIs('modul.konfigurasi')],
                    ['Pengaturan BPJS', 'fa-id-card-clip', route('integrasi.edit', 'bpjs'), request()->route('jenis') === 'bpjs'],
                    ['Pengaturan SatuSehat', 'fa-heart-pulse', route('integrasi.edit', 'satusehat'), request()->route('jenis') === 'satusehat'],
                    ['Pengaturan Dokumen', 'fa-file-signature', route('dokumen.edit'), request()->routeIs('dokumen.*')],
                ] as [$label, $ikon, $url, $aktif])
                    <a href="{{ $url }}" x-show="@js(mb_strtolower($label)).includes(cari.toLowerCase())"
                        class="flex min-h-9 items-center gap-3 border-0 border-l-3 border-solid px-5 py-2 text-sm uppercase no-underline {{ $aktif ? 'border-utama bg-[#F1F9F4] font-semibold text-utama' : 'border-transparent text-inherit' }}">
                        <i class="fa-solid {{ $ikon }} w-4" aria-hidden="true"></i> {{ $label }}
                    </a>
                @endforeach
            </aside>
            {{ $slot }}
        </div>
    </div>
</x-layouts.konfigurasi>
