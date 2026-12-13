<x-layouts.laporan title="Rekap Bulanan — Laporan" halaman="Rekap Kegiatan Bulanan">
    <form class="cp" method="GET" action="{{ route('laporan.bulanan') }}">
        <label class="flex items-center gap-2 text-[13px]">Bulan <input class="inp !w-[170px]" type="month" name="bulan" value="{{ $lap['bulan'] }}" aria-label="Bulan laporan"></label>
        <button class="btn" type="submit">Tampilkan</button>
        <a class="btn !ml-auto" href="{{ route('laporan.bulanan.cetak', ['bulan' => $lap['bulan']]) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i> Cetak</a>
    </form>
    <main class="flex flex-col gap-4 px-6 py-4">
        <div class="alert b">Rekap {{ $lap['periode'] }} dihitung dari data kunjungan SIMPUS. Disampaikan ke Dinas Kesehatan paling lambat tanggal 5 bulan berikutnya (Permenkes 31/2019 Pasal 12). Kunjungan batal, tidak hadir, dan belum check-in tidak dihitung.</div>
        @include('laporan._rekap', ['lap' => $lap, 'layar' => true])
    </main>
</x-layouts.laporan>
