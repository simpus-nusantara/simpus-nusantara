@php
    $isi = $surat->isi;
    $judul = \App\Models\Surat::JENIS[$surat->jenis][0];
    $umur = $pasien->tgl_lahir->diff($tanggal)->y;
    $tgl = fn ($t) => $t->translatedFormat('d F Y');
    $identitas = array_filter([
        'Nama' => $pasien->nama,
        'Tanggal Lahir / Umur' => $tgl($pasien->tgl_lahir).' / '.$umur.' tahun',
        'Jenis Kelamin' => $pasien->jk === 'P' ? 'Perempuan' : 'Laki-laki',
        'NIK' => $pasien->nik,
        'No. Rekam Medis' => $pasien->no_rm,
        'Pekerjaan' => $isi['pekerjaan'] ?? null,
        'Alamat' => $alamat,
    ]);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $judul }} — {{ $pasien->nama }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm 16mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e9ecef; color: #111; font: 14px/1.6 "Times New Roman", Times, serif; }
        .bar { position: sticky; top: 0; display: flex; gap: 8px; padding: 10px 16px; background: #fff; border-bottom: 1px solid #ccc; }
        .bar button, .bar a { padding: 7px 14px; border: 1px solid #15803D; border-radius: 6px; background: #15803D; color: #fff; font: 600 13px Arial, sans-serif; text-decoration: none; cursor: pointer; }
        .bar a { background: #fff; color: #15803D; }
        .kertas { width: 210mm; min-height: 297mm; margin: 16px auto; padding: 14mm 16mm; background: #fff; box-shadow: 0 1px 6px rgba(0,0,0,.2); }
        .kepala { border-bottom: 4px double #111; padding-bottom: 6px; margin-bottom: 18px; }
        .kepala.polos { text-align: center; }
        .kepala.polos b { display: block; font-size: 20px; text-transform: uppercase; }
        h1 { margin: 0; text-align: center; font-size: 17px; text-transform: uppercase; text-decoration: underline; }
        .nomor { text-align: center; margin-bottom: 18px; }
        table { border-collapse: collapse; margin: 6px 0 6px 24px; }
        td { padding: 1px 6px; vertical-align: top; }
        td:first-child { width: 190px; }
        .ttd { width: 260px; margin: 36px 0 0 auto; text-align: center; page-break-inside: avoid; }
        .ttd .ruang { height: 72px; }
        @media print { body { background: #fff; } .bar { display: none; } .kertas { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; } }
    </style>
</head>
<body>
<div class="bar">
    <button type="button" onclick="window.print()">Cetak</button>
    <a href="{{ route('pemeriksaan.edit', $kunjungan->id) }}">Kembali ke Pemeriksaan</a>
</div>
<div class="kertas">
    @if ($puskesmas->kop_surat)
        <x-kop-surat :puskesmas="$puskesmas" class="kepala" />
    @else
        <div class="kepala polos"><b>{{ $puskesmas->nama }}</b>{{ $puskesmas->alamat }}@if ($puskesmas->telepon) · Telp. {{ $puskesmas->telepon }}@endif</div>
    @endif

    <h1>{{ $judul }}</h1>
    <div class="nomor">Nomor: {{ $surat->nomor }}</div>

    <p>Yang bertanda tangan di bawah ini, dokter pada {{ $puskesmas->nama }}, menerangkan bahwa:</p>
    <table>
        @foreach ($identitas as $label => $nilai)
            <tr><td>{{ $label }}</td><td>:</td><td>{{ $nilai }}</td></tr>
        @endforeach
    </table>

    @if ($surat->jenis === 'sakit')
        <p>Berdasarkan hasil pemeriksaan, yang bersangkutan dalam keadaan <b>sakit</b> dan perlu beristirahat selama <b>{{ $isi['hari'] }} hari</b>, terhitung tanggal <b>{{ $tgl($mulai) }}</b> sampai dengan <b>{{ $tgl($mulai->copy()->addDays((int) $isi['hari'] - 1)) }}</b>.</p>
    @else
        <p>Telah diperiksa kesehatannya pada tanggal {{ $tgl($kunjungan->tanggal) }} dan dinyatakan <b>{{ mb_strtoupper($isi['hasil']) }}</b>.</p>
        <table>
            @foreach (array_filter(['Tinggi Badan' => ($isi['tinggi_badan'] ?? null) ? $isi['tinggi_badan'].' cm' : null, 'Berat Badan' => ($isi['berat_badan'] ?? null) ? $isi['berat_badan'].' kg' : null, 'Tekanan Darah' => ($isi['tekanan_darah'] ?? null) ? $isi['tekanan_darah'].' mmHg' : null, 'Buta Warna' => $isi['buta_warna'] ?? null]) as $label => $nilai)
                <tr><td>{{ $label }}</td><td>:</td><td>{{ $nilai }}</td></tr>
            @endforeach
        </table>
        <p>Surat keterangan ini dipergunakan untuk: <b>{{ $isi['keperluan'] }}</b>.</p>
    @endif

    @if ($isi['catatan'] ?? null)
        <p>Catatan: {{ $isi['catatan'] }}</p>
    @endif
    <p>Demikian surat keterangan ini dibuat agar dapat dipergunakan sebagaimana mestinya.</p>

    <div class="ttd">
        {{ $tgl($tanggal) }}<br>Dokter Pemeriksa,
        <div class="ruang"></div>
        <b><u>{{ $surat->nakes->nama }}</u></b>
        @if ($surat->nakes->getAttribute('sip'))<br>SIP: {{ $surat->nakes->getAttribute('sip') }}@endif
    </div>
</div>
</body>
</html>
