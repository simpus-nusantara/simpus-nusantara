@props(['title'])
<x-layouts.app :title="$title">
    <x-nav judul="Konfigurasi">
        <a @class(['m', 'on' => request()->routeIs('modul.konfigurasi', 'integrasi.*', 'satusehat.*', 'bpjsmon.*', 'dokumen.*')]) href="{{ route('modul.konfigurasi') }}"><i class="fa-solid fa-gear" aria-hidden="true"></i>Pengaturan</a>
        @foreach (['pengguna' => ['Pengguna & Peran', 'fa-users-gear'], 'poli' => ['Master Poli', null], 'nakes' => ['Master Nakes', null], 'tarif' => ['Master Tindakan', null]] as $slug => [$label, $ikon])
            <a @class(['m', 'on' => request()->routeIs("master.$slug.*")]) href="{{ route("master.$slug.index") }}">@if ($ikon)<i class="fa-solid {{ $ikon }}" aria-hidden="true"></i>@endif{{ $label }}</a>
        @endforeach
        <a @class(['m', 'on' => request()->routeIs('log', 'audit')]) href="{{ route('log') }}">Lain-lain</a>
    </x-nav>
    {{ $slot }}
</x-layouts.app>
