<x-laporan-kertas judul="Rekap Kegiatan Puskesmas Bulanan" :subjudul="'Periode '.$lap['periode']" :puskesmas="$puskesmas" :petugas="$petugas">
    @include('laporan._rekap', ['lap' => $lap, 'layar' => false])
</x-laporan-kertas>
