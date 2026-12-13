@props(['title'])
<x-layouts.app :title="$title">
    <x-nav judul="Laboratorium">
        <a @class(['m', 'on' => request()->routeIs('modul.lab', 'lab.hasil')]) href="{{ route('modul.lab') }}"><i class="fa-solid fa-vial-circle-check" aria-hidden="true"></i>Permintaan Lab</a>
        <a @class(['m', 'on' => request()->routeIs('lab.master')]) href="{{ route('lab.master') }}"><i class="fa-solid fa-vials" aria-hidden="true"></i>Master Tindakan Lab</a>
    </x-nav>
    {{ $slot }}
</x-layouts.app>
