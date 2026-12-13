<x-layouts.laporan title="{{ $lap['judul'] }} — Laporan" :halaman="$lap['judul']">
    @if ($mingguan)
        <form class="cp" method="GET" action="{{ route('laporan.mingguan') }}">
            <label class="flex items-center gap-2 text-[13px]">Tahun <input class="inp !w-[100px]" type="number" name="tahun" value="{{ $tahun }}" min="2000" max="2100"></label>
            <label class="flex items-center gap-2 text-[13px]">Minggu ke <input class="inp !w-[80px]" type="number" name="minggu" value="{{ $minggu }}" min="1" max="53"></label>
            <button class="btn" type="submit">Tampilkan</button>
            <a class="btn !ml-auto" href="{{ $urlCetak }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i> Cetak</a>
        </form>
    @else
        <form class="cp" method="GET" action="{{ route('laporan.program', $kunci) }}">
            <label class="flex items-center gap-2 text-[13px]">Formulir
                <select class="inp" onchange="location='{{ url('laporan/program') }}/'+this.value+'?bulan={{ $bulan }}'" aria-label="Pilih formulir">
                    @foreach (\App\Support\LaporanProgram::daftar() as $k => $judul)<option value="{{ $k }}" @selected($k === $kunci)>{{ $judul }}</option>@endforeach
                </select>
            </label>
            <label class="flex items-center gap-2 text-[13px]">Bulan <input class="inp !w-[170px]" type="month" name="bulan" value="{{ $bulan }}"></label>
            <button class="btn" type="submit">Tampilkan</button>
            <a class="btn !ml-auto" href="{{ $urlCetak }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i> Cetak</a>
        </form>
    @endif
    <main class="px-6 py-4">
        <div class="sheet overflow-x-auto p-4">
            <div class="mb-2 text-[14px] font-semibold">{{ $lap['judul'] }} — {{ $lap['periode'] }}</div>
            @include('laporan._tabel', ['lap' => $lap, 'layar' => true])
        </div>
    </main>
</x-layouts.laporan>
