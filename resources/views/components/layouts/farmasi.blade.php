@props(['title', 'halaman' => null])
<x-layouts.app :title="$title">
    <x-nav judul="Farmasi & Stok">
        <a class="m" href="{{ route('modul.antrean') }}"><i class="fa-solid fa-list-ol" aria-hidden="true"></i>Papan Antrean</a>
        @foreach ([
            ['farmasi.resep', 'Resep Masuk', 'fa-file-prescription', 'farmasi.resep'],
            ['master.obat.*', 'Data Obat', 'fa-pills', 'master.obat.index'],
            ['master.gudang.*', 'Master Gudang', 'fa-warehouse', 'master.gudang.index'],
            ['farmasi.distribusi', 'Distribusi Barang', 'fa-truck-ramp-box', 'farmasi.distribusi'],
            ['farmasi.mutasi*', 'Mutasi Barang', 'fa-right-left', 'farmasi.mutasi'],
            ['farmasi.opname*', 'Stock Opname', 'fa-clipboard-check', 'farmasi.opname'],
            ['farmasi.penerimaan*', 'Penerimaan Barang', 'fa-box-open', 'farmasi.penerimaan'],
        ] as [$rute, $label, $ikon, $tujuan])
            <a @class(['m', 'on' => request()->routeIs($rute, $rute === 'farmasi.resep' ? 'modul.farmasi' : $rute)]) href="{{ route($tujuan ?? $rute) }}"><i class="fa-solid {{ $ikon }}" aria-hidden="true"></i>{{ $label }}</a>
        @endforeach
    </x-nav>
    @if ($halaman)
        <div class="cp">
            <span class="crumb">Farmasi &amp; Stok / <b>{{ $halaman }}</b></span>
        </div>
    @endif
    {{ $slot }}
</x-layouts.app>
