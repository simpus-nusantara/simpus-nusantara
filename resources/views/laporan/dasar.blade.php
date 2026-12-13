@php
    $INP = 'inp !w-full';
    $nilai = fn (string $k) => old("data.{$k}", $isian[$k] ?? '');
@endphp
<x-layouts.laporan title="Data Dasar Puskesmas — Laporan" halaman="Formulir 1: Laporan Tahunan Data Dasar">
    <form class="cp" method="GET" action="{{ route('laporan.dasar') }}">
        <label class="flex items-center gap-2 text-[13px]">Tahun <input class="inp !w-[100px]" type="number" name="tahun" value="{{ $tahun }}" min="2000" max="2100" aria-label="Tahun laporan"></label>
        <button class="btn" type="submit">Tampilkan</button>
        <a class="btn !ml-auto" href="{{ route('laporan.dasar.cetak', ['tahun' => $tahun]) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i> Cetak</a>
    </form>

    <main class="flex flex-col gap-3 px-6 py-4">
        <x-pesan />
        <div class="alert b">Lampiran Permenkes 31/2019, Formulir 1. Disampaikan setiap tahun, paling lambat tanggal 5 Januari tahun berikutnya. Bagian SDM, alat kesehatan, dan sasaran program belum tersedia di halaman ini.
            @if ($tersimpan) Terakhir diisi oleh {{ $tersimpan->diisi_oleh }} pada {{ $tersimpan->updated_at->format('d/m/Y H:i') }}. @endif</div>

        <form method="POST" action="{{ route('laporan.dasar.simpan', ['tahun' => $tahun]) }}" class="flex flex-col gap-4">
            @csrf @method('PUT')
            <input type="hidden" name="tahun" value="{{ $tahun }}">
            @foreach ($bagian as $b)
                <section class="sheet overflow-x-auto">
                    <h2 class="border-b border-[#D9DFE5] bg-[#F8F9FA] px-4 py-2 text-[14px] font-semibold uppercase">{{ $b['judul'] }}</h2>
                    <table class="w-full border-collapse text-[14px]">
                        <tbody>
                        @foreach ($b['baris'] as $r)
                            @if (isset($r['h']))
                                <tr><th colspan="2" class="bg-[#F1F3F5] px-4 py-1.5 text-left text-[13px]">{{ $r['h'] }}</th></tr>
                            @else
                                <tr class="border-t border-[#E1E5EA] align-top">
                                    <td class="w-[48%] px-4 py-2"><label for="f-{{ $r['k'] }}">{{ $r['l'] }}</label></td>
                                    <td class="px-4 py-1.5">
                                        @switch($r['j'])
                                            @case('pilih')
                                                <select id="f-{{ $r['k'] }}" class="{{ $INP }}" name="data[{{ $r['k'] }}]">
                                                    <option value="">—</option>
                                                    @foreach ($r['o'] as $v => $t)
                                                        <option value="{{ $v }}" @selected((string) $nilai($r['k']) === (string) $v)>[{{ $v }}] {{ $t }}</option>
                                                    @endforeach
                                                </select>
                                                @break
                                            @case('banyak')
                                                <div class="flex flex-wrap gap-x-4 gap-y-1">
                                                    @foreach ($r['o'] as $v => $t)
                                                        <label class="flex items-center gap-1.5"><input type="checkbox" name="data[{{ $r['k'] }}][]" value="{{ $v }}" @checked(in_array((string) $v, array_map('strval', (array) $nilai($r['k'])), true))> {{ $t }}</label>
                                                    @endforeach
                                                </div>
                                                @break
                                            @case('angka')
                                                <div class="flex items-center gap-2"><input id="f-{{ $r['k'] }}" class="inp !w-[160px]" type="number" min="0" step="any" name="data[{{ $r['k'] }}]" value="{{ $nilai($r['k']) }}">@isset($r['s'])<span class="text-[13px] text-[#6B7280]">{{ $r['s'] }}</span>@endisset</div>
                                                @break
                                            @case('tgl')
                                                <input id="f-{{ $r['k'] }}" class="inp !w-[170px]" type="date" name="data[{{ $r['k'] }}]" value="{{ $nilai($r['k']) }}">
                                                @break
                                            @default
                                                <input id="f-{{ $r['k'] }}" class="{{ $INP }}" type="text" maxlength="255" name="data[{{ $r['k'] }}]" value="{{ $nilai($r['k']) }}">
                                        @endswitch
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                        </tbody>
                    </table>
                </section>
            @endforeach

            <section class="sheet overflow-x-auto">
                <h2 class="border-b border-[#D9DFE5] bg-[#F8F9FA] px-4 py-2 text-[14px] font-semibold uppercase">III.D Ketersediaan dan Kondisi Ruangan</h2>
                <table class="w-full min-w-[760px] border-collapse text-[14px]">
                    <thead><tr class="bg-[#F8F9FA] text-left text-[13px]"><th class="px-4 py-2">Sarana/ruang</th><th class="px-2">Ketersediaan</th><th class="px-2">Tahun pendirian</th><th class="px-2">Tahun renovasi</th><th class="px-2">Kondisi</th></tr></thead>
                    @foreach ($daftarRuang as $judul => $daftar)
                        <tbody>
                            <tr><th colspan="5" class="bg-[#F1F3F5] px-4 py-1.5 text-left text-[13px]">{{ $judul }}</th></tr>
                            @foreach ($daftar as $k => $label)
                                @php($r = $ruang[$k] ?? [])
                                <tr class="border-t border-[#E1E5EA]">
                                    <td class="px-4 py-1.5">{{ $label }}</td>
                                    <td class="px-2"><select class="inp" name="ruang[{{ $k }}][ada]" aria-label="Ketersediaan {{ $label }}"><option value="">—</option><option value="1" @selected(($r['ada'] ?? '') === '1')>[1] Ada</option><option value="2" @selected(($r['ada'] ?? '') === '2')>[2] Tidak ada</option></select></td>
                                    <td class="px-2"><input class="inp !w-[90px]" type="number" min="1900" max="2100" name="ruang[{{ $k }}][tahun]" value="{{ $r['tahun'] ?? '' }}" aria-label="Tahun pendirian {{ $label }}"></td>
                                    <td class="px-2"><input class="inp !w-[90px]" type="number" min="1900" max="2100" name="ruang[{{ $k }}][renovasi]" value="{{ $r['renovasi'] ?? '' }}" aria-label="Tahun renovasi {{ $label }}"></td>
                                    <td class="px-2"><select class="inp" name="ruang[{{ $k }}][kondisi]" aria-label="Kondisi {{ $label }}"><option value="">—</option>@foreach (\App\Support\FormulirDataDasar::kondisiRuang() as $v => $t)<option value="{{ $v }}" @selected(($r['kondisi'] ?? '') === (string) $v)>[{{ $v }}] {{ $t }}</option>@endforeach</select></td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </section>

            <div class="flex justify-end gap-2 pb-6">
                <button class="btn p" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Laporan {{ $tahun }}</button>
            </div>
        </form>
    </main>
</x-layouts.laporan>
