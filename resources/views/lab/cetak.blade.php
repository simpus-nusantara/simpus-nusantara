@php
    $tanda = ['H' => 'Tinggi', 'L' => 'Rendah', 'A' => 'Abnormal'];
    $pertama = collect($tes)->first();
    $dokter = $pertama['dokter'] ?? ($asal->nakes?->nama ?? '—');
    $petugas = collect($tes)->pluck('petugas')->filter()->unique()->implode(', ');
    $lengkap = collect($tes)->every(fn ($t) => ($t['status'] ?? '') === 'Selesai');
    $waktuHasil = collect($tes)->pluck('waktu_hasil')->filter()->last();
    $kontak = collect([$puskesmas->telepon ? 'Telp. '.$puskesmas->telepon : null, $puskesmas->email])->filter()->implode(' · ');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hasil Lab {{ $lab->no_antrean }} — {{ $pasien->nama }}</title>
    <style>
        @page { size: A4; margin: 14mm 14mm 16mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e9ecef; color: #111; font: 13px/1.45 "Times New Roman", Georgia, serif; }
        .bar { position: sticky; top: 0; display: flex; gap: 8px; padding: 10px 16px; background: #fff; border-bottom: 1px solid #ccc; font-family: system-ui, sans-serif; }
        .bar button, .bar a { padding: 7px 14px; border: 1px solid #714B67; border-radius: 6px; background: #714B67; color: #fff; font: 600 13px system-ui, sans-serif; text-decoration: none; cursor: pointer; }
        .bar a { background: #fff; color: #714B67; }
        .kertas { width: 210mm; min-height: 297mm; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 1px 6px rgba(0,0,0,.2); }
        .kop { text-align: center; padding-bottom: 8px; border-bottom: 3px double #111; }
        .kop .nama { font-size: 20px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; }
        .kop div { font-size: 12px; }
        h1 { margin: 14px 0 2px; text-align: center; font-size: 16px; text-decoration: underline; text-transform: uppercase; }
        .sub { margin-bottom: 10px; text-align: center; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; }
        .info td { padding: 1px 4px; vertical-align: top; }
        .info td:nth-child(1), .info td:nth-child(4) { width: 112px; white-space: nowrap; }
        .info td:nth-child(2), .info td:nth-child(5) { width: 8px; }
        .info td:nth-child(3) { width: 36%; }
        .hasil { margin-top: 6px; }
        .hasil th, .hasil td { border: 1px solid #111; padding: 3px 6px; text-align: left; }
        .hasil th { background: #eee; font-size: 12px; text-transform: uppercase; }
        .hasil .grup td { background: #f5f5f5; font-weight: 700; }
        .hasil .no, .hasil .c { text-align: center; }
        .hasil .abn { font-weight: 700; }
        .ttd { display: flex; justify-content: space-between; margin-top: 22px; page-break-inside: avoid; }
        .ttd div { width: 44%; text-align: center; }
        .ttd .garis { height: 64px; }
        .ttd b { text-decoration: underline; }
        .cat { margin-top: 12px; font-size: 11px; color: #333; }
        .draft { margin: 6px 0; padding: 4px 8px; border: 1px dashed #b42318; color: #b42318; text-align: center; font-weight: 700; }
        tr { page-break-inside: avoid; }
        @media print { body { background: #fff; } .bar { display: none; } .kertas { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; } }
    </style>
</head>
<body>
<div class="bar">
    <button type="button" onclick="window.print()">Cetak</button>
    <a href="{{ route('lab.hasil', $lab->id) }}">Kembali ke Hasil</a>
</div>
<div class="kertas">
    <div class="kop">
        <div class="nama">{{ $puskesmas->nama }}</div>
        @if ($puskesmas->alamat || $wilayah)<div>{{ collect([$puskesmas->alamat, $wilayah])->filter()->implode(', ') }}</div>@endif
        @if ($kontak)<div>{{ $kontak }}</div>@endif
    </div>

    <h1>Hasil Pemeriksaan Laboratorium</h1>
    <div class="sub">No. Antrean Lab {{ $lab->no_antrean }} · Permintaan #{{ $nomor }}</div>
    @unless ($lengkap)<div class="draft">HASIL BELUM LENGKAP — hanya sebagian pemeriksaan yang sudah terisi</div>@endunless

    <table class="info">
        <tr>
            <td>Nama Pasien</td><td>:</td><td><b>{{ $pasien->nama }}</b></td>
            <td>No. Registrasi</td><td>:</td><td>{{ $asal->registrasi->no_registrasi }}</td>
        </tr>
        <tr>
            <td>No. RM</td><td>:</td><td>{{ $pasien->no_rm }}</td>
            <td>Tgl. Order</td><td>:</td><td>{{ $pertama['waktu_order'] ?? $lab->tanggal->translatedFormat('d M Y') }}</td>
        </tr>
        <tr>
            <td>Umur / JK</td><td>:</td><td>{{ $pasien->tgl_lahir->age }} th / {{ $pasien->jk === 'P' ? 'Perempuan' : 'Laki-laki' }}</td>
            <td>Dokter Perujuk</td><td>:</td><td>{{ $dokter }}</td>
        </tr>
        <tr>
            <td>Tgl. Lahir</td><td>:</td><td>{{ $pasien->tgl_lahir->translatedFormat('d M Y') }}</td>
            <td>Asal Poli</td><td>:</td><td>{{ $asal->poli->nama }}</td>
        </tr>
        <tr>
            <td>Alamat</td><td>:</td><td>{{ $alamatPasien ?: '—' }}</td>
            <td>Penjamin</td><td>:</td><td>{{ $lab->jaminan }}</td>
        </tr>
    </table>

    <table class="hasil">
        <thead>
            <tr><th class="no" style="width:30px">No</th><th>Pemeriksaan</th><th style="width:90px">Hasil</th><th style="width:70px">Satuan</th><th style="width:150px">Nilai Normal</th><th style="width:70px">Ket.</th></tr>
        </thead>
        <tbody>
            @php($no = 0)
            @foreach ($tes as $t)
                @if (count($t['parameter']) > 1)
                    <tr class="grup"><td colspan="6">{{ $t['nama'] }}</td></tr>
                @endif
                @foreach ($t['parameter'] as $p)
                    <tr>
                        <td class="no">{{ ++$no }}</td>
                        <td>{{ count($t['parameter']) > 1 ? $p['nama'] : $t['nama'] }}</td>
                        <td @class(['abn' => $p['tanda']])>{{ $p['hasil'] !== '' ? $p['hasil'] : '—' }}</td>
                        <td>{{ $p['satuan'] ?: '' }}</td>
                        <td>{{ $p['rujukan'] ?: '' }}</td>
                        <td @class(['abn' => $p['tanda']])>{{ $p['tanda'] ? ($tanda[$p['tanda']] ?? '') : '' }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
    <div class="cat">Keterangan: hasil bercetak tebal berada di luar nilai normal. Nilai normal mengikuti jenis kelamin pasien bila dibedakan.</div>

    <div class="ttd">
        <div>
            Dokter Perujuk,
            <div class="garis"></div>
            <b>{{ $dokter }}</b>
        </div>
        <div>
            {{ $puskesmas->nama }}, {{ $waktuHasil ? substr($waktuHasil, 0, 11) : now($puskesmas->zona_waktu)->translatedFormat('d M Y') }}<br>
            Petugas Laboratorium,
            <div class="garis"></div>
            <b>{{ $petugas ?: '................................' }}</b>
        </div>
    </div>
    <div class="cat" style="margin-top:14px">Dicetak {{ $dicetak }} oleh {{ auth()->user()->nama }}</div>
</div>
<script>
    // Dialog cetak (kertas A4 dari @page) langsung terbuka setelah halaman siap; tombol Cetak untuk mengulang.
    window.addEventListener('load', () => setTimeout(() => window.print(), 250));
</script>
</body>
</html>
