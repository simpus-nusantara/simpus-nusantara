@php
    $rp = fn (int $n) => 'Rp '.number_format($n, 0, ',', '.');
    $kontak = collect([$puskesmas->telepon ? 'Telp. '.$puskesmas->telepon : null, $puskesmas->email])->filter()->implode(' · ');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kwitansi {{ $bayar->no_kwitansi }} — {{ $pasien->nama }}</title>
    <style>
        @page { size: A4; margin: 14mm 14mm 16mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e9ecef; color: #111; font: 13px/1.45 "Times New Roman", Georgia, serif; }
        .bar { position: sticky; top: 0; display: flex; gap: 8px; padding: 10px 16px; background: #fff; border-bottom: 1px solid #ccc; font-family: system-ui, sans-serif; }
        .bar button, .bar a { padding: 7px 14px; border: 1px solid #714B67; border-radius: 6px; background: #714B67; color: #fff; font: 600 13px system-ui, sans-serif; text-decoration: none; cursor: pointer; }
        .bar a { background: #fff; color: #714B67; }
        .kertas { width: 210mm; min-height: 148mm; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 1px 6px rgba(0,0,0,.2); }
        .kop { text-align: center; padding-bottom: 8px; border-bottom: 3px double #111; }
        .kop .nama { font-size: 20px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; }
        .kop div { font-size: 12px; }
        h1 { margin: 14px 0 2px; text-align: center; font-size: 17px; letter-spacing: 3px; text-decoration: underline; }
        .sub { margin-bottom: 10px; text-align: center; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; }
        .info td { padding: 1px 4px; vertical-align: top; }
        .info td:nth-child(1), .info td:nth-child(4) { width: 112px; white-space: nowrap; }
        .info td:nth-child(2), .info td:nth-child(5) { width: 8px; }
        .info td:nth-child(3) { width: 36%; }
        .rincian { margin-top: 8px; }
        .rincian th, .rincian td { border: 1px solid #111; padding: 3px 6px; text-align: left; }
        .rincian th { background: #eee; font-size: 12px; text-transform: uppercase; }
        .rincian .no, .rincian .c { text-align: center; }
        .rincian .r { text-align: right; white-space: nowrap; }
        .rincian tfoot td { font-weight: 700; }
        .terbilang { margin-top: 8px; padding: 6px 8px; border: 1px solid #111; font-style: italic; }
        .ttd { display: flex; justify-content: space-between; margin-top: 20px; page-break-inside: avoid; }
        .ttd div { width: 44%; text-align: center; }
        .ttd .garis { height: 64px; }
        .ttd b { text-decoration: underline; }
        .lunas { display: inline-block; margin-top: 8px; padding: 2px 12px; border: 2px solid #1a7f37; color: #1a7f37; font: 700 14px system-ui, sans-serif; letter-spacing: 2px; transform: rotate(-4deg); }
        .cat { margin-top: 12px; font-size: 11px; color: #333; }
        tr { page-break-inside: avoid; }
        @media print { body { background: #fff; } .bar { display: none; } .kertas { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; } }
    </style>
</head>
<body>
<div class="bar">
    <button type="button" onclick="window.print()">Cetak</button>
    <a href="{{ route('modul.pendaftaran', ['tab' => 6]) }}">Kembali ke Daftar Kunjungan</a>
</div>
<div class="kertas">
    <div class="kop">
        <div class="nama">{{ $puskesmas->nama }}</div>
        @if ($puskesmas->alamat || $wilayah)<div>{{ collect([$puskesmas->alamat, $wilayah])->filter()->implode(', ') }}</div>@endif
        @if ($kontak)<div>{{ $kontak }}</div>@endif
    </div>

    <h1>KWITANSI</h1>
    @if ($bayar->batal_at)
        <div style="margin:6px 0;padding:6px;border:2px solid #b42318;color:#b42318;text-align:center;font-weight:700;letter-spacing:2px">DIBATALKAN — {{ $bayar->batal_at->format('d-m-Y H:i') }} — {{ $bayar->batal_alasan }}</div>
    @endif
    <div class="sub">No. {{ $bayar->no_kwitansi }}</div>

    <table class="info">
        <tr>
            <td>Telah terima dari</td><td>:</td><td><b>{{ $pasien->nama }}</b></td>
            <td>No. Registrasi</td><td>:</td><td>{{ $kunjungan->registrasi->no_registrasi }}</td>
        </tr>
        <tr>
            <td>No. RM</td><td>:</td><td>{{ $pasien->no_rm }}</td>
            <td>Tanggal Bayar</td><td>:</td><td>{{ $bayar->dibayar_at->translatedFormat('d M Y H:i') }}</td>
        </tr>
        <tr>
            <td>Poli</td><td>:</td><td>{{ $kunjungan->poli->nama }}</td>
            <td>Dokter</td><td>:</td><td>{{ $kunjungan->nakes?->nama ?? '—' }}</td>
        </tr>
        <tr>
            <td>Penjamin</td><td>:</td><td>{{ $kunjungan->jaminan }}</td>
            <td>Cara Bayar</td><td>:</td><td>{{ $bayar->metode }}</td>
        </tr>
    </table>

    <table class="rincian">
        <thead><tr><th class="no" style="width:30px">No</th><th>Rincian Layanan</th><th style="width:110px">Jenis</th><th class="c" style="width:50px">Jml</th><th class="r" style="width:100px">Tarif</th><th class="r" style="width:110px">Subtotal</th></tr></thead>
        <tbody>
            @foreach ($bayar->rincian as $i => $b)
                <tr><td class="no">{{ $i + 1 }}</td><td>{{ $b['nama'] }}</td><td>{{ $b['jenis'] }}</td><td class="c">{{ $b['qty'] }}</td><td class="r">{{ $rp($b['tarif']) }}</td><td class="r">{{ $rp($b['subtotal']) }}</td></tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr><td colspan="5" class="r">Total</td><td class="r">{{ $rp($bayar->total) }}</td></tr>
            <tr><td colspan="5" class="r">Dibayar ({{ $bayar->metode }})</td><td class="r">{{ $rp($bayar->dibayar) }}</td></tr>
            @if ($bayar->kembalian > 0)<tr><td colspan="5" class="r">Kembalian</td><td class="r">{{ $rp($bayar->kembalian) }}</td></tr>@endif
        </tfoot>
    </table>
    <div class="terbilang">Terbilang: <b>{{ ucfirst($terbilang) }}</b></div>

    <div class="ttd">
        <div>@unless ($bayar->batal_at)<span class="lunas">LUNAS</span>@endunless</div>
        <div>
            {{ $puskesmas->nama }}, {{ $bayar->dibayar_at->translatedFormat('d M Y') }}<br>
            Kasir,
            <div class="garis"></div>
            <b>{{ $bayar->kasir ?? '................................' }}</b>
        </div>
    </div>
    <div class="cat">Kwitansi ini sah sebagai bukti pembayaran. Dicetak {{ $dicetak }} oleh {{ auth()->user()->nama }}.</div>
</div>
<script>
    // Dialog cetak (kertas A4 dari @page) langsung terbuka setelah halaman siap; tombol Cetak untuk mengulang.
    window.addEventListener('load', () => setTimeout(() => window.print(), 250));
</script>
</body>
</html>
