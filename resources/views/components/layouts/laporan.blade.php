@props(['title', 'halaman' => null])
<x-layouts.app :title="$title">
    <x-nav judul="Laporan">
        <a @class(['m', 'on' => request()->routeIs('laporan.dasar', 'modul.laporan')]) href="{{ route('laporan.dasar') }}"><i class="fa-solid fa-file-lines" aria-hidden="true"></i>Data Dasar (Tahunan)</a>
        <a @class(['m', 'on' => request()->routeIs('laporan.program')]) href="{{ route('laporan.program', 10) }}"><i class="fa-solid fa-table-list" aria-hidden="true"></i>Formulir Program</a>
        <a @class(['m', 'on' => request()->routeIs('laporan.manual')]) href="{{ route('laporan.manual', 4) }}"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>Formulir Isian</a>
        <a @class(['m', 'on' => request()->routeIs('laporan.mingguan')]) href="{{ route('laporan.mingguan') }}"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>Mingguan KLB</a>
        <a @class(['m', 'on' => request()->routeIs('laporan.bulanan')]) href="{{ route('laporan.bulanan') }}"><i class="fa-solid fa-chart-column" aria-hidden="true"></i>Rekap Bulanan</a>
    </x-nav>
    @if ($halaman)
        <div class="cp"><span class="crumb">Laporan / <b>{{ $halaman }}</b></span></div>
    @endif
    {{ $slot }}
</x-layouts.app>
