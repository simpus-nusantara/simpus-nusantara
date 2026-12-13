@props(['title'])
@php($peran = auth()->user()->peran)
<x-layouts.app :title="$title">
    <x-nav judul="Pemeriksaan">
        @if ($peran->boleh(\App\Enums\Modul::Antrean))
            <a class="m" href="{{ route('modul.antrean') }}"><i class="fa-solid fa-list-ol" aria-hidden="true"></i>Antrean Poli</a>
        @endif
        <a class="m on" href="{{ route('modul.pemeriksaan') }}"><i class="fa-solid fa-stethoscope" aria-hidden="true"></i>Pemeriksaan</a>
        @if ($peran->boleh(\App\Enums\Modul::Lab))
            <a class="m" href="{{ route('modul.lab') }}"><i class="fa-solid fa-flask" aria-hidden="true"></i>Laboratorium</a>
        @endif
        @if ($peran->boleh(\App\Enums\Modul::Farmasi))
            <a class="m" href="{{ route('modul.farmasi') }}"><i class="fa-solid fa-pills" aria-hidden="true"></i>Farmasi</a>
        @endif
    </x-nav>
    {{ $slot }}
</x-layouts.app>
