@php
    $rute = route('modul.lab');
    $ke = fn (array $ubah) => $rute.'?'.http_build_query(array_filter(array_merge(request()->query(), ['page' => null], $ubah), fn ($v) => $v !== null && $v !== ''));
    $TH = 'border-r border-[#E1E5EA] px-3 py-2 font-semibold last:border-r-0';
    $TD = 'border-r border-[#E1E5EA] px-3 py-2 last:border-r-0';
    $menunggu = $tab === 'menunggu';
@endphp
<x-layouts.lab title="Permintaan Lab — Laboratorium">
    <form class="cp" method="GET" action="{{ $rute }}">
        <span class="crumb">Laboratorium / <b>Permintaan Lab</b></span>
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label class="flex items-center gap-2 text-[13px]">Dari <input class="inp !w-[150px]" type="date" name="dari" value="{{ $dari }}" aria-label="Dari tanggal"></label>
        <label class="flex items-center gap-2 text-[13px]">Sampai <input class="inp !w-[150px]" type="date" name="sampai" value="{{ $sampai }}" aria-label="Sampai tanggal"></label>
        <div class="search !order-4 !ml-auto !flex-[0_1_360px] !min-w-[240px]">
            <input class="sin" name="q" value="{{ $q }}" placeholder="Cari nama, No. RM, atau No. Registrasi…" aria-label="Cari permintaan lab">
            <button type="submit" class="border-0 bg-transparent" aria-label="Cari"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>
        </div>
    </form>

    <nav class="tbar">
        <a @class(['tb', 'on' => $menunggu]) href="{{ $ke(['tab' => 'menunggu']) }}">Menunggu Hasil<span class="n">{{ $jumlah['menunggu'] }}</span></a>
        <a @class(['tb', 'on' => ! $menunggu]) href="{{ $ke(['tab' => 'selesai']) }}">Selesai<span class="n">{{ $jumlah['selesai'] }}</span></a>
    </nav>

    <main class="flex flex-col gap-3 px-6 py-4">
        <x-pesan />
        <div class="sheet overflow-x-auto">
            <table class="w-full min-w-[1000px] border-collapse text-[14px]">
                <thead>
                    <tr class="border-y border-[#D9DFE5] bg-[#F8F9FA] text-left text-[13px] uppercase">
                        <th class="{{ $TH }}" style="width:56px">No</th>
                        <th class="{{ $TH }}">Tanggal</th>
                        <th class="{{ $TH }}">No. Registrasi / Antrean</th>
                        <th class="{{ $TH }}">Pasien</th>
                        <th class="{{ $TH }}">Poli Asal / Dokter Pengorder</th>
                        <th class="{{ $TH }}">Pemeriksaan</th>
                        <th class="{{ $TH }}">Progres</th>
                        <th class="{{ $TH }} w-[1%] whitespace-nowrap text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($daftar as $i => $p)
                        @php($k = $p)
                        <tr class="border-t border-[#EDF0F2] align-top">
                            <td class="{{ $TD }}">{{ $daftar->firstItem() + $i }}</td>
                            <td class="{{ $TD }} whitespace-nowrap">{{ $k->tanggal->translatedFormat('d M Y') }}</td>
                            <td class="{{ $TD }}">{{ $k->registrasi->no_registrasi }}<div class="muted text-[13px]">{{ $k->no_antrean }}</div></td>
                            <td class="{{ $TD }}"><b>{{ $k->pasien->nama }}</b><div class="muted text-[13px]">{{ $k->pasien->no_rm }} · {{ $k->pasien->jk === 'P' ? 'Perempuan' : 'Laki-laki' }}, {{ $k->pasien->tgl_lahir->age }} th</div></td>
                            <td class="{{ $TD }}">{{ $k->perujuk?->poli->nama ?? '—' }}<div class="muted text-[13px]">Dokter: {{ collect($k->item)->first()['dokter'] ?? ($k->nakes?->nama ?? '—') }}</div></td>
                            <td class="{{ $TD }}"><b class="text-[13px]">Permintaan #{{ $k->lab_permintaan }}</b><div>{{ collect($p->item)->pluck('nama')->implode(', ') }}</div></td>
                            <td class="{{ $TD }} whitespace-nowrap"><span class="badge {{ $p->tes_selesai === $p->jumlah_tes ? 'b-g' : 'b-o' }}">{{ $p->tes_selesai }}/{{ $p->jumlah_tes }} selesai</span>@if ($petugas = collect($p->item)->pluck('petugas')->filter()->unique()->implode(', '))<div class="muted text-[13px]">Petugas: {{ $petugas }}</div>@endif</td>
                            <td class="{{ $TD }} w-[1%] whitespace-nowrap text-right"><a class="btn sm {{ $menunggu ? 'p' : '' }}" href="{{ route('lab.hasil', $p->id) }}"><i class="fa-solid fa-vial-circle-check" aria-hidden="true"></i> {{ $menunggu ? 'Input Hasil' : 'Lihat Hasil' }}</a></td>
                        </tr>
                    @empty
                        <tr class="border-t border-[#EDF0F2]"><td colspan="8" class="muted px-3 py-9 text-center">{{ $menunggu ? 'Tidak ada permintaan lab yang menunggu hasil pada rentang tanggal ini.' : 'Belum ada hasil lab yang selesai pada rentang tanggal ini.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-paginasi :daftar="$daftar" :ukuran="$ukuran" />
        <div class="alert b"><span>Setiap order lab dari dokter menjadi kunjungan ke Laboratorium (juga tampil di daftar kunjungan). Isi hasil per parameter; pemeriksaan dianggap selesai bila semua parameternya terisi.</span></div>
    </main>
</x-layouts.lab>
