@php
    $isi = max(1, (int) $obat->isi);
    $setara = fn (int $kecil) => $kecil >= $isi ? number_format(intdiv($kecil, $isi), 0, ',', '.').' '.$obat->satuan_besar.($kecil % $isi ? ' + '.number_format($kecil % $isi, 0, ',', '.').' '.$obat->satuan_kecil : '') : '—';
@endphp
<x-layouts.farmasi :title="'Stok '.$obat->nama.' — Farmasi & Stok'" halaman="Stok Obat">
    <x-pesan />
    <main class="flex flex-col gap-4 p-6">
        <div class="rounded-lg border border-[#D9DFE5] bg-white p-5">
            <div class="flex flex-wrap items-start gap-3">
                <div>
                    <h1 class="m-0 text-[20px] font-semibold">{{ $obat->nama }}</h1>
                    <div class="muted text-[13px]">{{ $obat->kode }} · {{ $obat->tipe }} · {{ $obat->sediaan }} · 1 {{ $obat->satuan_besar }} = {{ $obat->isi }} {{ $obat->satuan_kecil }}</div>
                </div>
                <a class="btn ml-auto" href="{{ route('master.obat.index') }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Kembali ke Data Obat</a>
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <div><div class="muted text-[12.5px]">Total semua gudang</div><div class="text-[22px] font-bold">{{ number_format($total, 0, ',', '.') }} <span class="text-[14px] font-semibold">{{ $obat->satuan_kecil }}</span></div><div class="muted text-[12.5px]">{{ $setara($total) }}</div></div>
                <div><div class="muted text-[12.5px]">Stok minimum</div><div class="text-[22px] font-bold">{{ number_format($obat->stok_minimum, 0, ',', '.') }} <span class="text-[14px] font-semibold">{{ $obat->satuan_kecil }}</span></div></div>
                <div class="self-center">
                    @if ($total <= 0)<span class="badge b-r">Stok habis</span>
                    @elseif ($total < $obat->stok_minimum)<span class="badge b-o">Di bawah stok minimum</span>
                    @else<span class="badge b-g">Stok aman</span>@endif
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach ($ringkas as $r)
                <a href="{{ request()->fullUrlWithQuery(['gudang' => $pilih === $r['gudang']->id ? null : $r['gudang']->id, 'page' => null]) }}" @class(['rounded-lg border px-3 py-2 no-underline', 'border-[#6F3F64] bg-[#F7F1F6]' => $pilih === $r['gudang']->id, 'border-[#D9DFE5] bg-white' => $pilih !== $r['gudang']->id])>
                    <div class="muted text-[12px]"><i class="fa-solid fa-warehouse" aria-hidden="true"></i> {{ $r['gudang']->nama }}</div>
                    <b>{{ number_format($r['total'], 0, ',', '.') }}</b> <span class="muted text-[12.5px]">{{ $obat->satuan_kecil }}</span>
                </a>
            @endforeach
        </div>

        <form method="GET" class="flex flex-wrap items-center gap-3">
            <select name="gudang" class="inp !w-auto" aria-label="Gudang" onchange="this.form.submit()">
                <option value="">Semua gudang</option>
                @foreach ($gudang as $g)<option value="{{ $g->id }}" @selected($pilih === $g->id)>{{ $g->nama }}</option>@endforeach
            </select>
            <select name="ed" class="inp !w-auto" aria-label="Kedaluwarsa" onchange="this.form.submit()">
                <option value="">Semua batch</option>
                <option value="segera" @selected($ed === 'segera')>Kedaluwarsa dalam 3 bulan ({{ $jumlahSegera }})</option>
                <option value="lewat" @selected($ed === 'lewat')>Sudah kedaluwarsa</option>
            </select>
            <input type="search" name="q" value="{{ $q }}" class="inp !w-[240px] ml-auto" placeholder="Cari nomor batch…" aria-label="Cari batch">
            @if ($q !== '' || $ed !== '' || $pilih !== '')<a class="btn" href="{{ route('farmasi.stok', $obat->id) }}">Reset</a>@endif
        </form>

        <div class="overflow-x-auto rounded-lg border border-[#D9DFE5] bg-white">
            <table class="w-full text-left text-[13.5px]">
                <thead class="bg-[#F7F8FA]"><tr><th class="px-4 py-3">Gudang</th><th class="px-4 py-3">Batch</th><th class="px-4 py-3">Kedaluwarsa</th><th class="px-4 py-3 text-right">Stok ({{ $obat->satuan_kecil }})</th><th class="px-4 py-3 text-right">Setara</th><th class="px-4 py-3">Status</th></tr></thead>
                <tbody>
                    @forelse ($daftar as $r)
                        @php($hari = $r['kadaluarsa'] ? (int) today()->diffInDays($r['kadaluarsa'], false) : null)
                        <tr class="border-t border-[#EDF0F2]">
                            <td class="px-4 py-3">{{ $r['gudang']->nama }}</td>
                            <td class="px-4 py-3 font-semibold">{{ $r['batch'] !== '' ? $r['batch'] : 'Tanpa batch' }}</td>
                            <td class="px-4 py-3">{{ $r['kadaluarsa']?->format('d-m-Y') ?: '—' }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format($r['stok'], 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right">{{ $setara($r['stok']) }}</td>
                            <td class="px-4 py-3">
                                @if ($hari === null)<span class="muted">—</span>
                                @elseif ($hari < 0)<span class="badge b-r">Kedaluwarsa</span>
                                @elseif ($hari <= \App\Http\Controllers\Farmasi\StokObatController::HARI_SEGERA)<span class="badge b-o">{{ $hari }} hari lagi</span>
                                @else<span class="badge b-g">Aman</span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted p-8 text-center">{{ $q !== '' || $ed !== '' || $pilih !== '' ? 'Tidak ada batch yang cocok dengan filter.' : 'Belum ada stok untuk obat ini.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-paginasi :daftar="$daftar" :ukuran="$ukuran" />
    </main>
</x-layouts.farmasi>
