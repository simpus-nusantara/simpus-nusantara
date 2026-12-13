@props(['title'])
<x-layouts.app :title="$title">
    <x-nav judul="Pendaftaran & Kunjungan">
        <a @class(['m', 'on' => request()->routeIs('pasien.index', 'pasien.show', 'pasien.edit')]) href="{{ route('pasien.index') }}"><i class="fa-solid fa-users" aria-hidden="true"></i>Database Pasien</a>
        <a @class(['m', 'on' => request()->routeIs('pasien.create')]) href="{{ route('pasien.create') }}"><i class="fa-solid fa-user-plus" aria-hidden="true"></i>Pendaftaran Pasien Baru</a>
        <a @class(['m', 'on' => request()->routeIs('kunjungan.daftar', 'kunjungan.tiket')]) href="{{ route('kunjungan.daftar') }}"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>Pendaftaran Kunjungan</a>
        <a @class(['m', 'on' => request()->routeIs('modul.pendaftaran')]) href="{{ route('modul.pendaftaran') }}"><i class="fa-solid fa-calendar-day" aria-hidden="true"></i>Kunjungan Hari Ini</a>
    </x-nav>
    {{ $slot }}
</x-layouts.app>
