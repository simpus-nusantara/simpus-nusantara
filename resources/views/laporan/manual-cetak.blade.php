@php($bagian = $f['bagian'] ?? [])
<x-laporan-kertas :judul="'Laporan '.$f['judul']" :subjudul="'Formulir '.$kunci.' — Periode '.$periode" :puskesmas="$puskesmas" :petugas="$petugas" :lebar="$f['jenis'] === 'daftar'">
    @if ($f['jenis'] === 'daftar')
        <table>
            <tr><th>No</th>@foreach ($f['kolom'] as $kol)<th>{{ $kol }}</th>@endforeach</tr>
            @for ($r = 0; $r < $f['baris']; $r++)
                <tr><td class="c">{{ $r + 1 }}</td>@foreach ($f['kolom'] as $i => $kol)<td>{{ $data[$r][$i] ?? '' }}</td>@endforeach</tr>
            @endfor
        </table>
    @else
        @foreach (array_values(array_keys($bagian)) as $b => $judul)
            <h2>{{ $judul }}</h2>
            <table>
                <tr><th style="width:36px">No</th><th>Kegiatan</th>@foreach ($f['kolom'] as $kol)<th style="width:{{ $f['jenis'] === 'teks' ? '40%' : '90px' }}">{{ $kol }}</th>@endforeach</tr>
                @foreach (array_values($bagian)[$b] as $r => $label)
                    <tr><td class="c">{{ $r + 1 }}</td><td>{{ $label }}</td>@foreach ($f['kolom'] as $i => $kol)<td class="{{ $f['jenis'] === 'angka' ? 'r' : '' }}">{{ $data["{$b}-{$r}"][$i] ?? '' }}</td>@endforeach</tr>
                @endforeach
            </table>
        @endforeach
    @endif
</x-laporan-kertas>
