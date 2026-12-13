@php
    $bagian = $f['bagian'] ?? [];
    $nilai = fn ($k, $i) => old("isi.{$k}.{$i}", $data[$k][$i] ?? '');
@endphp
<x-layouts.laporan :title="'Formulir '.$kunci.' — Laporan'" :halaman="'Formulir '.$kunci.': '.$f['judul']">
    <form class="cp" method="GET" action="{{ route('laporan.manual', $kunci) }}">
        <label class="flex items-center gap-2 text-[13px]">Formulir
            <select class="inp !max-w-[360px]" onchange="location='{{ url('laporan/formulir') }}/'+this.value" aria-label="Pilih formulir">
                @foreach ($daftar as $k => $d)<option value="{{ $k }}" @selected((string) $k === $kunci)>Formulir {{ $k }} — {{ $d['judul'] }}</option>@endforeach
            </select>
        </label>
        <label class="flex items-center gap-2 text-[13px]">{{ ['bulan' => 'Bulan', 'tahun' => 'Tahun', 'tanggal' => 'Tanggal'][$f['periode']] }}
            <input class="inp !w-[170px]" type="{{ $inputPeriode }}" name="periode" value="{{ $periode }}" @if ($f['periode'] === 'tahun') min="2000" max="2100" @endif>
        </label>
        <button class="btn" type="submit">Tampilkan</button>
        <a class="btn !ml-auto" href="{{ route('laporan.manual.cetak', ['kunci' => $kunci, 'periode' => $periode]) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i> Cetak</a>
    </form>
    <main class="flex flex-col gap-3 px-6 py-4">
        <x-pesan />
        <div class="alert b">Formulir ini diisi manual karena datanya belum dicatat di SIMPUS. Isian per desa/kelurahan pada lampiran juknis diringkas menjadi total wilayah kerja puskesmas.</div>
        <form method="POST" action="{{ route('laporan.manual.simpan', $kunci) }}" class="flex flex-col gap-4">
            @csrf @method('PUT')
            <input type="hidden" name="periode" value="{{ $periode }}">
            @if ($f['jenis'] === 'daftar')
                <section class="sheet overflow-x-auto">
                    <table class="w-full min-w-[1000px] border-collapse text-[13px]">
                        <thead><tr class="bg-[#F8F9FA] text-left"><th class="px-2 py-2">No</th>@foreach ($f['kolom'] as $kol)<th class="px-2">{{ $kol }}</th>@endforeach</tr></thead>
                        <tbody>
                        @for ($r = 0; $r < $f['baris']; $r++)
                            <tr class="border-t border-[#E1E5EA]"><td class="px-2 py-1">{{ $r + 1 }}</td>
                                @foreach ($f['kolom'] as $i => $kol)<td class="px-1 py-1"><input class="inp !w-full" maxlength="200" name="isi[{{ $r }}][{{ $i }}]" value="{{ old("isi.{$r}.{$i}", $data[$r][$i] ?? '') }}" aria-label="{{ $kol }} baris {{ $r + 1 }}"></td>@endforeach
                            </tr>
                        @endfor
                        </tbody>
                    </table>
                </section>
            @else
                @foreach (array_values(array_keys($bagian)) as $b => $judul)
                    <section class="sheet overflow-x-auto">
                        <h2 class="border-b border-[#D9DFE5] bg-[#F8F9FA] px-4 py-2 text-[14px] font-semibold">{{ $judul }}</h2>
                        <table class="w-full border-collapse text-[14px]">
                            @if (count($f['kolom']) > 1)<thead><tr class="text-left text-[13px]"><th class="px-4 py-1">Kegiatan</th>@foreach ($f['kolom'] as $kol)<th class="px-2">{{ $kol }}</th>@endforeach</tr></thead>@endif
                            <tbody>
                            @foreach (array_values($bagian)[$b] as $r => $label)
                                <tr class="border-t border-[#E1E5EA]">
                                    <td class="px-4 py-1.5">{{ $r + 1 }}. {{ $label }}</td>
                                    @foreach ($f['kolom'] as $i => $kol)
                                        <td class="w-[{{ $f['jenis'] === 'teks' ? '45%' : '130px' }}] px-2 py-1">
                                            @if ($f['jenis'] === 'teks')<input class="inp !w-full" maxlength="500" name="isi[{{ $b }}-{{ $r }}][{{ $i }}]" value="{{ $nilai("{$b}-{$r}", $i) }}" aria-label="{{ $label }}">
                                            @else<input class="inp !w-[120px]" type="number" min="0" step="any" name="isi[{{ $b }}-{{ $r }}][{{ $i }}]" value="{{ $nilai("{$b}-{$r}", $i) }}" aria-label="{{ $label }} {{ $kol }}">@endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </section>
                @endforeach
            @endif
            <div class="flex justify-end pb-6"><button class="btn p" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Formulir {{ $kunci }}</button></div>
        </form>
    </main>
</x-layouts.laporan>
