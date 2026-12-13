@php
    $teks = function (array $r) use ($isian) {
        $v = $isian[$r['k']] ?? '';
        if ($r['j'] === 'pilih') { return $v === '' ? '' : '['.$v.'] '.($r['o'][$v] ?? ''); }
        if ($r['j'] === 'banyak') { return collect((array) $v)->map(fn ($x) => '['.$x.'] '.($r['o'][$x] ?? ''))->implode('; '); }
        return trim($v.' '.($v !== '' ? ($r['s'] ?? '') : ''));
    };
@endphp
<x-laporan-kertas judul="Laporan Tahunan Data Dasar Puskesmas" :subjudul="'Tahun '.$tahun.' — Lampiran Permenkes 31/2019, Formulir 1'" :puskesmas="$puskesmas" :petugas="$petugas">
    @foreach ($bagian as $b)
        <h2>{{ $b['judul'] }}</h2>
        <table>
            @foreach ($b['baris'] as $r)
                @if (isset($r['h']))
                    <tr class="sh"><th colspan="2">{{ $r['h'] }}</th></tr>
                @else
                    <tr><td style="width:55%">{{ $r['l'] }}</td><td>{{ $teks($r) }}</td></tr>
                @endif
            @endforeach
        </table>
    @endforeach
    <h2>III.D Ketersediaan dan Kondisi Ruangan</h2>
    <table>
        <tr><th>Sarana/ruang</th><th>Ketersediaan</th><th>Tahun pendirian</th><th>Tahun renovasi</th><th>Kondisi</th></tr>
        @foreach ($daftarRuang as $judul => $daftar)
            <tr class="sh"><th colspan="5">{{ $judul }}</th></tr>
            @foreach ($daftar as $k => $label)
                @php($r = $ruang[$k] ?? [])
                <tr><td>{{ $label }}</td><td>{{ ($r['ada'] ?? '') === '' ? '' : '['.$r['ada'].'] '.\App\Support\FormulirDataDasar::ketersediaan()[$r['ada']] }}</td><td class="c">{{ $r['tahun'] ?? '' }}</td><td class="c">{{ $r['renovasi'] ?? '' }}</td><td>{{ ($r['kondisi'] ?? '') === '' ? '' : '['.$r['kondisi'].'] '.\App\Support\FormulirDataDasar::kondisiRuang()[$r['kondisi']] }}</td></tr>
            @endforeach
        @endforeach
    </table>
</x-laporan-kertas>
