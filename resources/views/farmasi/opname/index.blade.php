<x-layouts.farmasi title="Stock Opname — Farmasi & Stok" halaman="Stock Opname">
    <x-pesan />
    <main class="flex flex-col gap-4 p-6">
        <form method="GET" class="flex flex-wrap items-center gap-3">
            <a class="btn p" href="{{ route('farmasi.opname.create') }}"><i class="fa-solid fa-plus" aria-hidden="true"></i> Opname Baru</a>
            <label class="flex items-center gap-2 text-[13px]">Dari <input type="date" name="dari" value="{{ $dari }}" class="inp !w-auto" onchange="this.form.submit()"></label>
            <label class="flex items-center gap-2 text-[13px]">Sampai <input type="date" name="sampai" value="{{ $sampai }}" class="inp !w-auto" onchange="this.form.submit()"></label>
            @if ($dari || $sampai)<a class="btn" href="{{ request()->fullUrlWithQuery(['dari' => null, 'sampai' => null, 'page' => null]) }}">Reset tanggal</a>@endif
            <input type="search" name="q" value="{{ $q }}" class="inp !w-[260px] ml-auto" placeholder="Cari nomor opname…" aria-label="Cari opname">
        </form>
        <div class="overflow-x-auto rounded-lg border border-[#D9DFE5] bg-white">
            <table class="w-full text-left text-[13.5px]">
                <thead class="bg-[#F7F8FA]"><tr><th class="px-4 py-3">No. Opname</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Gudang</th><th class="px-4 py-3 text-right">Item</th><th class="px-4 py-3 text-right">Total selisih</th></tr></thead>
                <tbody>
                    @forelse ($daftar as $o)
                        <tr class="border-t border-[#EDF0F2]">
                            <td class="px-4 py-3"><a class="font-bold" href="{{ route('farmasi.opname.show', $o->id) }}">{{ $o->nomor }}</a></td>
                            <td class="px-4 py-3">{{ $o->tanggal->format('d-m-Y') }}</td>
                            <td class="px-4 py-3">{{ $o->gudang->nama }}</td>
                            <td class="px-4 py-3 text-right">{{ $o->item_count }}</td>
                            <td class="px-4 py-3 text-right">{{ (int) $o->total_selisih > 0 ? '+' : '' }}{{ number_format((int) $o->total_selisih, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted p-8 text-center">Belum ada stock opname.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-paginasi :daftar="$daftar" :ukuran="$ukuran" />
    </main>
</x-layouts.farmasi>
