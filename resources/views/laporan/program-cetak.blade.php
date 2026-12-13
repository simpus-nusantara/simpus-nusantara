<x-laporan-kertas :judul="$lap['judul']" :subjudul="$lap['periode']" :puskesmas="$puskesmas" :petugas="$petugas" :lebar="count($lap['kolom']) > 8">
    @include('laporan._tabel', ['lap' => $lap, 'layar' => false])
</x-laporan-kertas>
