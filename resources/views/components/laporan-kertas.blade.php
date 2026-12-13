@props(['judul', 'puskesmas', 'petugas', 'subjudul' => null, 'lebar' => false])
@php($kontak = collect([$puskesmas->alamat, $puskesmas->telepon ? 'Telp. '.$puskesmas->telepon : null, $puskesmas->email])->filter()->implode(' · '))
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $judul }} — {{ $puskesmas->nama }}</title>
    <style>
        @page { size: A4 {{ $lebar ? 'landscape' : '' }}; margin: 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e9ecef; color: #111; font: 12px/1.4 "Times New Roman", Georgia, serif; }
        .bar { position: sticky; top: 0; display: flex; gap: 8px; padding: 10px 16px; background: #fff; border-bottom: 1px solid #ccc; font-family: system-ui, sans-serif; }
        .bar button { padding: 7px 14px; border: 1px solid #714B67; border-radius: 6px; background: #714B67; color: #fff; font: 600 13px system-ui, sans-serif; cursor: pointer; }
        .kertas { width: {{ $lebar ? '297mm' : '210mm' }}; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 1px 6px rgba(0,0,0,.2); }
        .kop { text-align: center; padding-bottom: 8px; border-bottom: 3px double #111; }
        .kop .nama { font-size: 19px; font-weight: 700; text-transform: uppercase; }
        h1 { margin: 12px 0 2px; text-align: center; font-size: 15px; text-transform: uppercase; }
        .sub { margin-bottom: 10px; text-align: center; }
        h2 { margin: 14px 0 4px; font-size: 13px; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        th, td { border: 1px solid #111; padding: 2px 6px; text-align: left; vertical-align: top; }
        th { background: #eee; }
        .r { text-align: right; } .c { text-align: center; } .sh th { background: #f6f6f6; }
        .ttd { margin: 22px 0 0 auto; width: 240px; text-align: center; page-break-inside: avoid; }
        .ttd .garis { height: 60px; }
        @media print { body { background: #fff; } .bar { display: none; } .kertas { margin: 0; padding: 0; box-shadow: none; width: auto; } }
    </style>
</head>
<body>
    <div class="bar"><button type="button" onclick="window.print()">Cetak</button></div>
    <div class="kertas">
        <div class="kop"><div class="nama">{{ $puskesmas->nama }}</div><div>{{ $kontak }}</div></div>
        <h1>{{ $judul }}</h1>
        @if ($subjudul)<div class="sub">{{ $subjudul }}</div>@endif
        {{ $slot }}
        <div class="ttd">
            <div>{{ now()->locale('id')->translatedFormat('d F Y') }}</div>
            <div>Kepala Puskesmas</div>
            <div class="garis"></div>
            <div>(............................................)</div>
            <div style="font-size:10px;margin-top:6px">Dicetak oleh {{ $petugas->nama }}</div>
        </div>
    </div>
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
</body>
</html>
