@php
    $T = $layar ? 'w-full border-collapse text-[14px]' : '';
    $th = $layar ? 'border border-[#E1E5EA] bg-[#F8F9FA] px-3 py-2 text-left' : '';
    $td = $layar ? 'border border-[#E1E5EA] px-3 py-1.5' : '';
    $rp = fn (int $n) => 'Rp '.number_format($n, 0, ',', '.');
    $kotak = fn (string $judul) => $layar ? '<h2 class="text-[14px] font-semibold uppercase">'.e($judul).'</h2>' : '<h2>'.e($judul).'</h2>';
@endphp
<section class="{{ $layar ? 'sheet overflow-x-auto p-4' : '' }}">
    {!! $kotak('A. Ringkasan Kunjungan') !!}
    <table class="{{ $T }}">
        <tr><th class="{{ $th }}">Total kunjungan poli</th><td class="{{ $td }}">{{ $lap['total'] }}</td><th class="{{ $th }}">Pasien (unik)</th><td class="{{ $td }}">{{ $lap['pasien'] }}</td></tr>
        <tr><th class="{{ $th }}">Pasien baru</th><td class="{{ $td }}">{{ $lap['baru'] }}</td><th class="{{ $th }}">Pasien lama</th><td class="{{ $td }}">{{ $lap['lama'] }}</td></tr>
        <tr><th class="{{ $th }}">Laki-laki</th><td class="{{ $td }}">{{ $lap['laki'] }}</td><th class="{{ $th }}">Perempuan</th><td class="{{ $td }}">{{ $lap['perempuan'] }}</td></tr>
        <tr><th class="{{ $th }}">Penjamin Umum</th><td class="{{ $td }}">{{ $lap['umum'] }}</td><th class="{{ $th }}">Penjamin BPJS</th><td class="{{ $td }}">{{ $lap['bpjs'] }}</td></tr>
    </table>
</section>
<section class="{{ $layar ? 'sheet overflow-x-auto p-4' : '' }}">
    {!! $kotak('B. Kunjungan per Poli') !!}
    <table class="{{ $T }}">
        <tr><th class="{{ $th }}">Poli</th><th class="{{ $th }}">Total</th><th class="{{ $th }}">L</th><th class="{{ $th }}">P</th><th class="{{ $th }}">Umum</th><th class="{{ $th }}">BPJS</th></tr>
        @forelse ($lap['per_poli'] as $nama => $r)
            <tr><td class="{{ $td }}">{{ $nama }}</td><td class="{{ $td }}">{{ $r['total'] }}</td><td class="{{ $td }}">{{ $r['L'] }}</td><td class="{{ $td }}">{{ $r['P'] }}</td><td class="{{ $td }}">{{ $r['umum'] }}</td><td class="{{ $td }}">{{ $r['bpjs'] }}</td></tr>
        @empty
            <tr><td colspan="6" class="{{ $td }}">Tidak ada kunjungan pada bulan ini.</td></tr>
        @endforelse
    </table>
</section>
<section class="{{ $layar ? 'sheet overflow-x-auto p-4' : '' }}">
    {!! $kotak('C. Kunjungan menurut Kelompok Umur') !!}
    <table class="{{ $T }}">
        <tr><th class="{{ $th }}">Kelompok umur</th><th class="{{ $th }}">L</th><th class="{{ $th }}">P</th><th class="{{ $th }}">Jumlah</th></tr>
        @foreach ($lap['umur'] as $label => $r)
            <tr><td class="{{ $td }}">{{ $label }}</td><td class="{{ $td }}">{{ $r['L'] }}</td><td class="{{ $td }}">{{ $r['P'] }}</td><td class="{{ $td }}">{{ $r['L'] + $r['P'] }}</td></tr>
        @endforeach
    </table>
</section>
<section class="{{ $layar ? 'sheet overflow-x-auto p-4' : '' }}">
    {!! $kotak('D. 10 Besar Penyakit (Diagnosa Primer, ICD-10)') !!}
    <table class="{{ $T }}">
        <tr><th class="{{ $th }}">No</th><th class="{{ $th }}">Kode</th><th class="{{ $th }}">Penyakit</th><th class="{{ $th }}">L</th><th class="{{ $th }}">P</th><th class="{{ $th }}">Jumlah</th></tr>
        @forelse ($lap['penyakit']->take(10) as $i => $r)
            <tr><td class="{{ $td }}">{{ $i + 1 }}</td><td class="{{ $td }}">{{ $r['kode'] }}</td><td class="{{ $td }}">{{ $r['nama'] }}</td><td class="{{ $td }}">{{ $r['L'] }}</td><td class="{{ $td }}">{{ $r['P'] }}</td><td class="{{ $td }}">{{ $r['total'] }}</td></tr>
        @empty
            <tr><td colspan="6" class="{{ $td }}">Belum ada diagnosa pada bulan ini.</td></tr>
        @endforelse
    </table>
</section>
<section class="{{ $layar ? 'sheet overflow-x-auto p-4' : '' }}">
    {!! $kotak('E. Pelayanan Penunjang dan Penerimaan') !!}
    <table class="{{ $T }}">
        <tr><th class="{{ $th }}">Kunjungan laboratorium</th><td class="{{ $td }}">{{ $lap['penunjang']['lab'] }}</td></tr>
        <tr><th class="{{ $th }}">Resep diserahkan (farmasi)</th><td class="{{ $td }}">{{ $lap['penunjang']['resep'] }}</td></tr>
        <tr><th class="{{ $th }}">Transaksi kasir</th><td class="{{ $td }}">{{ $lap['penunjang']['pembayaran'] }}</td></tr>
        <tr><th class="{{ $th }}">Total penerimaan</th><td class="{{ $td }}">{{ $rp($lap['penunjang']['pendapatan']) }}</td></tr>
        @foreach ($lap['penunjang']['per_metode'] as $m => $n)
            <tr><td class="{{ $td }}">&nbsp;&nbsp;{{ $m }}</td><td class="{{ $td }}">{{ $rp($n) }}</td></tr>
        @endforeach
    </table>
</section>
<section class="{{ $layar ? 'sheet overflow-x-auto p-4' : '' }}">
    {!! $kotak('F. Kunjungan Harian') !!}
    <table class="{{ $T }}">
        <tr>@for ($h = 1; $h <= $lap['hari']; $h++)<th class="{{ $th }} !px-1 text-center">{{ $h }}</th>@endfor</tr>
        <tr>@for ($h = 1; $h <= $lap['hari']; $h++)<td class="{{ $td }} !px-1 text-center">{{ $lap['harian'][$h] ?? 0 }}</td>@endfor</tr>
    </table>
</section>
