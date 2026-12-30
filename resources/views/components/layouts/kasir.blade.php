@props(['title', 'halaman' => null])
<x-layouts.app :title="$title">
    <x-nav judul="Kasir">
        <a class="m" href="{{ route('modul.antrean') }}"><i class="fa-solid fa-list-ol" aria-hidden="true"></i>Papan Antrean</a>
        <a @class(['m', 'on' => request()->routeIs('kasir.antrean', 'modul.kasir')]) href="{{ route('kasir.antrean') }}"><i class="fa-solid fa-cash-register" aria-hidden="true"></i>Antrean Pembayaran</a>
        <a @class(['m', 'on' => request()->routeIs('kasir.riwayat')]) href="{{ route('kasir.riwayat') }}"><i class="fa-solid fa-receipt" aria-hidden="true"></i>Riwayat Pembayaran</a>
        <a @class(['m', 'on' => request()->routeIs('kasir.tutup*')]) href="{{ route('kasir.tutup') }}"><i class="fa-solid fa-lock" aria-hidden="true"></i>Tutup Kasir</a>
        @if (auth()->user()->peran->boleh(\App\Enums\Modul::Konfigurasi))
            <a class="m" href="{{ route('master.tarif.index') }}"><i class="fa-solid fa-tags" aria-hidden="true"></i>Master Tarif</a>
        @endif
    </x-nav>
    @if ($halaman)
        <div class="cp"><span class="crumb">Kasir / <b>{{ $halaman }}</b></span></div>
    @endif
    {{ $slot }}
</x-layouts.app>
