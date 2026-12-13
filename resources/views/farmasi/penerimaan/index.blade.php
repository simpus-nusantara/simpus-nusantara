<x-layouts.farmasi title="Penerimaan Barang — Farmasi & Stok" halaman="Penerimaan Barang">
    <x-pesan />
    <main class="flex flex-col gap-4 p-6">
        <form method="GET" class="flex flex-wrap items-center gap-3">
            <a class="btn p" href="{{ route('farmasi.penerimaan.create') }}"><i class="fa-solid fa-plus" aria-hidden="true"></i> Terima Barang</a>
            <select name="jenis" class="inp !w-auto" aria-label="Jenis penerimaan" onchange="this.form.submit()">
                <option value="">Semua jenis</option>
                @foreach (\App\Models\Penerimaan::JENIS as $k => $label)
                    <option value="{{ $k }}" @selected($jenis === $k)>{{ $label }}</option>
                @endforeach
            </select>
            <label class="flex items-center gap-2 text-[13px]">Dari <input type="date" name="dari" value="{{ $dari }}" class="inp !w-auto" onchange="this.form.submit()"></label>
            <label class="flex items-center gap-2 text-[13px]">Sampai <input type="date" name="sampai" value="{{ $sampai }}" class="inp !w-auto" onchange="this.form.submit()"></label>
            @if ($dari || $sampai)<a class="btn" href="{{ request()->fullUrlWithQuery(['dari' => null, 'sampai' => null, 'page' => null]) }}">Reset tanggal</a>@endif
            <input type="search" name="q" value="{{ $q }}" class="inp !w-[280px] ml-auto" placeholder="Cari nomor, pemasok, atau no. dokumen…" aria-label="Cari penerimaan">
        </form>
        <div class="overflow-x-auto rounded-lg border border-[#D9DFE5] bg-white">
            <table class="w-full text-left text-[13.5px]">
                <thead class="bg-[#F7F8FA]"><tr>
                    <th class="px-4 py-3">No. Penerimaan</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Jenis</th>
                    <th class="px-4 py-3">Pemasok / Pengirim</th><th class="px-4 py-3">Gudang</th><th class="px-4 py-3 text-right">Item</th>
                </tr></thead>
                <tbody>
                    @forelse ($daftar as $p)
                        <tr class="border-t border-[#EDF0F2]">
                            <td class="px-4 py-3"><a class="font-bold" href="{{ route('farmasi.penerimaan.show', $p->id) }}">{{ $p->nomor }}</a></td>
                            <td class="px-4 py-3">{{ $p->tanggal->format('d-m-Y') }}</td>
                            <td class="px-4 py-3"><span class="badge b-g">{{ $p->jenisLabel() }}</span></td>
                            <td class="px-4 py-3">{{ $p->sumber ?: '—' }}</td>
                            <td class="px-4 py-3">{{ $p->gudang->nama }}</td>
                            <td class="px-4 py-3 text-right">{{ $p->item_count }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted p-8 text-center">Belum ada penerimaan barang.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-paginasi :daftar="$daftar" :ukuran="$ukuran" />
    </main>
</x-layouts.farmasi>
