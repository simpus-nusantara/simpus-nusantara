<x-layouts.farmasi :title="'Mutasi '.$m->nomor" halaman="Mutasi Barang">
    <x-pesan />
    <main class="flex flex-col gap-4 p-6">
        <div class="rounded-lg border border-[#D9DFE5] bg-white p-5">
            <div class="mb-4 flex flex-wrap items-center gap-3">
                <h1 class="m-0 text-[20px] font-semibold">{{ $m->nomor }}</h1>
                <a class="btn ml-auto" href="{{ route('farmasi.mutasi') }}">Kembali ke daftar</a>
            </div>
            <dl class="grid gap-x-8 gap-y-3 text-[14px] sm:grid-cols-2 lg:grid-cols-3">
                @foreach (['Tanggal mutasi' => $m->tanggal->format('d-m-Y'), 'Dari gudang' => $m->asal->nama, 'Ke gudang' => $m->tujuan->nama, 'Dicatat oleh' => $m->user?->nama, 'Catatan' => $m->catatan] as $k => $v)
                    <div><dt class="muted text-[12.5px]">{{ $k }}</dt><dd class="m-0 font-semibold">{{ $v ?: '—' }}</dd></div>
                @endforeach
            </dl>
        </div>
        <div class="overflow-x-auto rounded-lg border border-[#D9DFE5] bg-white">
            <table class="w-full text-left text-[13.5px]">
                <thead class="bg-[#F7F8FA]"><tr><th class="px-4 py-3">Barang</th><th class="px-4 py-3">Batch</th><th class="px-4 py-3">Kedaluwarsa</th><th class="px-4 py-3 text-right">Jumlah</th><th class="px-4 py-3 text-right">Dalam satuan terkecil</th></tr></thead>
                <tbody>
                    @foreach ($m->item as $i)
                        <tr class="border-t border-[#EDF0F2]">
                            <td class="px-4 py-3"><b>{{ $i->obat->nama }}</b><div class="muted text-[12.5px]">{{ $i->obat->kode }}</div></td>
                            <td class="px-4 py-3">{{ $i->batch ?: 'Tanpa batch' }}</td>
                            <td class="px-4 py-3">{{ $i->kadaluarsa?->format('d-m-Y') ?: '—' }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format($i->jumlah, 0, ',', '.') }} {{ $i->satuan === 'besar' ? $i->obat->satuan_besar : $i->obat->satuan_kecil }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format($i->jumlah_kecil, 0, ',', '.') }} {{ $i->obat->satuan_kecil }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </main>
</x-layouts.farmasi>
