@php
    $noRujukan = $kunjungan->no_kunjungan_bpjs ?: $kunjungan->registrasi?->no_registrasi;
    $titik = '........................................';
    $poliTujuan = ($tujuan['nmSubSpesialis'] ?? '') ?: ($tujuan['nmSpesialis'] ?? '');
    $tglRencana = ! empty($tujuan['tglEstRujuk']) ? \Illuminate\Support\Carbon::parse($tujuan['tglEstRujuk']) : null;
    $tanggalSurat = ($pemeriksaan->pulang_at ?? now($puskesmas->zona_waktu))->format('d-m-Y');
    $berlaku = ($tglRencana ?? ($pemeriksaan->pulang_at ?? now($puskesmas->zona_waktu)))->copy()->addMonthsNoOverflow(3)->subDay()->format('d-m-Y');
    $diagnosa = collect($pemeriksaan->diagnosa ?? []);
    $utama = $diagnosa->first();
    $diagnosaTeks = $diagnosa->map(fn ($d) => trim(($d['nama'] ?? '').' ('.($d['kode'] ?? '').')'))->implode('; ');
    $tindakan = collect($pemeriksaan->tindakan ?? [])->map(fn ($t) => $t['nama'] ?? '')->filter();
    $resep = collect($pemeriksaan->resep ?? [])->map(fn ($r) => trim(($r['nama'] ?? '').' '.($r['qty'] ?? '')))->filter();
    $diberikan = $tindakan->merge($resep)->implode(', ');
    $tacc = collect([$tujuan['kdTacc'] ?? null, $tujuan['alasanTacc'] ?? null])->filter(fn ($x) => $x !== null && $x !== '' && (string) $x !== '-1')->implode(' — ');
    $fmt = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t)->format('d-m-Y') : '';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Surat Rujukan {{ $kunjungan->no_antrean }} — {{ $pasien->nama }}</title>
    <style>
        @page { size: A4 landscape; margin: 10mm 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e9ecef; color: #111; font: 13px/1.45 Arial, Helvetica, sans-serif; }
        .bar { position: sticky; top: 0; display: flex; gap: 8px; padding: 10px 16px; background: #fff; border-bottom: 1px solid #ccc; }
        .bar button, .bar a { padding: 7px 14px; border: 1px solid #15803D; border-radius: 6px; background: #15803D; color: #fff; font: 600 13px Arial, sans-serif; text-decoration: none; cursor: pointer; }
        .bar a { background: #fff; color: #15803D; }
        .kertas { width: 297mm; min-height: 200mm; margin: 16px auto; padding: 10mm 12mm; background: #fff; box-shadow: 0 1px 6px rgba(0,0,0,.2); }
        .atas { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
        .atas .kiri b { display: block; font-size: 17px; text-transform: uppercase; }
        .atas .kiri span { font-size: 12px; }
        .atas .kanan { display: grid; grid-template-columns: auto auto; gap: 2px 28px; font-size: 12px; }
        h1 { margin: 10px 0 8px; text-align: center; font-size: 17px; text-transform: uppercase; }
        .luar { border: 1.5px solid #111; padding: 14px 16px 18px; }
        .kotak { border: 1.5px solid #111; padding: 8px 14px 12px; margin-bottom: 14px; }
        table { border-collapse: collapse; }
        td { padding: 1px 4px; vertical-align: top; }
        td.k { white-space: nowrap; }
        td.t { width: 14px; text-align: center; }
        .kt { width: 190px; }
        .box { display: inline-block; min-width: 76px; padding: 4px 10px; border: 1px solid #111; text-align: center; }
        .dua { display: grid; grid-template-columns: 1.5fr 1fr; gap: 12px; margin-top: 8px; }
        .ttd { text-align: center; page-break-inside: avoid; }
        .ttd .garis { height: 54px; }
        .draft { margin: 6px 0; padding: 4px 8px; border: 1px dashed #b42318; color: #b42318; text-align: center; font-weight: 700; }
        .cat { margin-top: 6px; font-size: 10px; color: #444; }
        @media print { body { background: #fff; } .bar { display: none; } .kertas { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; } }
    </style>
</head>
<body>
<div class="bar">
    <button type="button" onclick="window.print()">Cetak</button>
    <a href="{{ route('pemeriksaan.edit', $kunjungan->id) }}">Kembali ke Pemeriksaan</a>
</div>
<div class="kertas">
    <div class="atas">
        <div class="kiri"><img src="{{ asset('img/logo-bpjs-kesehatan.png') }}" alt="BPJS Kesehatan" style="height:44px;display:block;margin-bottom:4px"><b>{{ $puskesmas->nama }}</b><span>{{ collect([$puskesmas->alamat, $wilayah])->filter()->implode(', ') }}@if ($puskesmas->telepon) · Telp. {{ $puskesmas->telepon }}@endif</span></div>
        <div class="kanan">
            <b>Kabupaten / Kota</b><span>{{ $kabupaten ?: '—' }}</span>
            <b>Jaminan</b><span>{{ $kunjungan->jaminan }}</span>
        </div>
    </div>

    <h1>Surat Rujukan {{ $vertikal ? 'FKTP' : 'Horizontal' }}</h1>
    @unless ($pemeriksaan->terkunci)<div class="draft">PEMERIKSAAN BELUM DISELESAIKAN — surat ini berdasarkan data yang tersimpan sementara</div>@endunless

    <div class="luar">
        <div class="kotak" style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px">
            <table>
                <tr><td class="k kt">No Rujukan</td><td class="t">:</td><td>{{ $noRujukan ?: '—' }}</td></tr>
                <tr><td class="k kt">FKTP</td><td class="t">:</td><td>{{ $puskesmas->nama }}@if ($puskesmas->kode_bpjs) ({{ $puskesmas->kode_bpjs }})@endif</td></tr>
                <tr><td class="k kt">Kabupaten / Kota</td><td class="t">:</td><td>{{ $kabupaten ?: '—' }}</td></tr>
            </table>
            @if ($noRujukan)<div style="width:300px;height:56px;margin-top:2px">{!! \App\Support\Barcode128::svg($noRujukan, 56) !!}</div>@endif
        </div>

        <table>
            <tr><td class="k kt">Kepada Yth. TS Dokter</td><td class="t">:</td><td>{{ $vertikal ? ($poliTujuan ?: $titik) : 'Dokter Pemeriksa' }}</td></tr>
            <tr><td class="k kt">Di</td><td class="t">:</td><td>{{ $vertikal ? (($tujuan['nmppk'] ?? '') ?: $titik) : $titik }}</td></tr>
        </table>
        <p style="margin:10px 0 8px">Mohon pemeriksaan dan penanganan lebih lanjut pasien :</p>

        <div class="dua">
            <table>
                <tr><td class="k kt">Nama</td><td class="t">:</td><td><b>{{ $pasien->nama }}</b></td></tr>
                <tr><td class="k kt">No. Kartu BPJS</td><td class="t">:</td><td>{{ $pasien->no_bpjs ?: '—' }}</td></tr>
                <tr><td class="k kt">Diagnosa</td><td class="t">:</td><td>{{ $diagnosaTeks ?: '—' }}</td></tr>
                <tr><td class="k kt">Telah diberikan</td><td class="t">:</td><td>{{ $diberikan }}</td></tr>
                <tr><td class="k kt">Tacc</td><td class="t">:</td><td>{{ $tacc }}</td></tr>
            </table>
            <table>
                <tr>
                    <td class="k">Umur : <b>{{ $pasien->tgl_lahir->age }}</b></td>
                    <td class="k">Tgl. Lahir : <b>{{ $pasien->tgl_lahir->format('d-m-Y') }}</b></td>
                </tr>
                <tr>
                    <td class="k" style="padding-top:8px">Jenis Kelamin : <span class="box">{{ $pasien->jk }}</span> (L / P)</td>
                    <td></td>
                </tr>
                <tr><td colspan="2" class="k" style="padding-top:8px">Catatan : {{ $tujuan['catatan'] ?? '' }}</td></tr>
            </table>
        </div>

        <p style="margin:14px 0 8px">Atas bantuannya, kami ucapkan terima kasih</p>

        <div class="dua" style="margin-top:0">
            <table>
                @if ($vertikal)
                    <tr><td class="k kt">Tgl. Rencana Berkunjung</td><td class="t">:</td><td>{{ $tglRencana?->format('d-m-Y') ?? '—' }}</td></tr>
                    @if (! empty($tujuan['nmSarana']))<tr><td class="k kt">Sarana</td><td class="t">:</td><td>{{ $tujuan['nmSarana'] }}</td></tr>@endif
                @endif
                <tr><td colspan="3" style="padding-top:10px">Surat rujukan berlaku 1 [satu] kali kunjungan, berlaku sampai dengan : <b>{{ $berlaku }}</b></td></tr>
            </table>
            <div class="ttd">
                Salam Sejawat, {{ $tanggalSurat }}
                <div class="garis"></div>
                ( {{ $dokter ?: $titik }} )
            </div>
        </div>
    </div>
    <div class="cat">Dicetak {{ $dicetak }} oleh {{ auth()->user()->nama }} · RM {{ $pasien->no_rm }}</div>
</div>
<script>
    window.addEventListener('load', () => setTimeout(() => window.print(), 250));
</script>
</body>
</html>
