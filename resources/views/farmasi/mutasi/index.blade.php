<x-layouts.farmasi title="Mutasi Barang — Farmasi & Stok" halaman="Mutasi Barang">
    <x-pesan />
    <main class="flex flex-col gap-4 p-6">
        <form method="GET" class="flex flex-wrap items-center gap-3">
            <a class="btn p" href="{{ route('farmasi.mutasi.create') }}"><i class="fa-solid fa-plus" aria-hidden="true"></i> Mutasi Baru</a>
            <label class="flex items-center gap-2 text-[13px]">Dari <input type="date" name="dari" value="{{ $dari }}" class="inp !w-auto" onchange="this.form.submit()"></label>
            <label class="flex items-center gap-2 text-[13px]">Sampai <input type="date" name="sampai" value="{{ $sampai }}" class="inp !w-auto" onchange="this.form.submit()"></label>
            @if ($dari || $sampai)<a class="btn" href="{{ request()->fullUrlWithQuery(['dari' => null, 'sampai' => null, 'page' => null]) }}">Reset tanggal</a>@endif
            <input type="search" name="q" value="{{ $q }}" class="inp !w-[260px] ml-auto" placeholder="Cari nomor mutasi…" aria-label="Cari mutasi">
        </form>
        <div class="overflow-x-auto rounded-lg border border-[#D9DFE5] bg-white">
            <table class="w-full text-left text-[13.5px]">
                <thead class="bg-[#F7F8FA]"><tr><th class="px-4 py-3">No. Mutasi</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Dari gudang</th><th class="px-4 py-3">Ke gudang</th><th class="px-4 py-3 text-right">Item</th></tr></thead>
                <tbody>
                    @forelse ($daftar as $m)
                        <tr class="border-t border-[#EDF0F2]">
                            <td class="px-4 py-3"><a class="font-bold" href="{{ route('farmasi.mutasi.show', $m->id) }}">{{ $m->nomor }}</a></td>
                            <td class="px-4 py-3">{{ $m->tanggal->format('d-m-Y') }}</td>
                            <td class="px-4 py-3">{{ $m->asal->nama }}</td>
                            <td class="px-4 py-3">{{ $m->tujuan->nama }}</td>
                            <td class="px-4 py-3 text-right">{{ $m->item_count }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted p-8 text-center">Belum ada mutasi barang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-paginasi :daftar="$daftar" :ukuran="$ukuran" />
    </main>
</x-layouts.farmasi>
