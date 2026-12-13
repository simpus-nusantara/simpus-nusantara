<x-layouts.farmasi :title="'Opname '.$o->nomor" halaman="Stock Opname">
    <x-pesan />
    <main class="flex flex-col gap-4 p-6">
        <div class="rounded-lg border border-[#D9DFE5] bg-white p-5">
            <div class="mb-4 flex flex-wrap items-center gap-3">
                <h1 class="m-0 text-[20px] font-semibold">{{ $o->nomor }}</h1>
                <a class="btn ml-auto" href="{{ route('farmasi.opname') }}">Kembali ke daftar</a>
            </div>
            <dl class="grid gap-x-8 gap-y-3 text-[14px] sm:grid-cols-2 lg:grid-cols-4">
                @foreach (['Tanggal opname' => $o->tanggal->format('d-m-Y'), 'Gudang' => $o->gudang->nama, 'Dicatat oleh' => $o->user?->nama, 'Catatan' => $o->catatan] as $k => $v)
                    <div><dt class="muted text-[12.5px]">{{ $k }}</dt><dd class="m-0 font-semibold">{{ $v ?: '—' }}</dd></div>
                @endforeach
            </dl>
        </div>
        <div class="overflow-x-auto rounded-lg border border-[#D9DFE5] bg-white">
            <table class="w-full text-left text-[13.5px]">
                <thead class="bg-[#F7F8FA]"><tr><th class="px-4 py-3">Barang</th><th class="px-4 py-3">Batch</th><th class="px-4 py-3">Kedaluwarsa</th><th class="px-4 py-3 text-right">Stok sistem</th><th class="px-4 py-3 text-right">Stok fisik</th><th class="px-4 py-3 text-right">Selisih</th><th class="px-4 py-3">Keterangan</th></tr></thead>
                <tbody>
                    @foreach ($o->item as $i)
                        <tr @class(['border-t border-[#EDF0F2]', 'bg-[#FFF6E5]' => $i->selisih !== 0])>
                            <td class="px-4 py-3"><b>{{ $i->obat->nama }}</b><div class="muted text-[12.5px]">{{ $i->obat->kode }} · {{ $i->obat->satuan_kecil }}</div></td>
                            <td class="px-4 py-3">{{ $i->batch ?: 'Tanpa batch' }}</td>
                            <td class="px-4 py-3">{{ $i->kadaluarsa?->format('d-m-Y') ?: '—' }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format($i->stok_sistem, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format($i->stok_fisik, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-bold">{{ $i->selisih > 0 ? '+' : '' }}{{ number_format($i->selisih, 0, ',', '.') }}</td>
                            <td class="px-4 py-3">{{ $i->keterangan ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </main>
</x-layouts.farmasi>
