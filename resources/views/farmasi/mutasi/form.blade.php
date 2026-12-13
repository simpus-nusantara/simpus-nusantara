<x-layouts.farmasi title="Mutasi Baru — Farmasi & Stok" halaman="Mutasi Barang">
    <x-pesan />
    <form method="POST" action="{{ route('farmasi.mutasi.store') }}" class="flex flex-col gap-4 p-6"
        x-data="mutasi(@js(['obat' => $obat, 'stok' => $stok, 'asal' => old('gudang_asal_id', $gudang->first()?->id), 'item' => old('item', [])]))" @submit="sibuk = true">
        @csrf
        <div class="rounded-lg border border-[#D9DFE5] bg-white p-5">
            <h1 class="mt-0 mb-4 text-[18px] font-semibold">Data Mutasi</h1>
            <div class="grid gap-4 md:grid-cols-4">
                <div>
                    <label for="tanggal" class="font-bold">Tanggal mutasi <span class="text-[#B42318]">*</span></label>
                    <input id="tanggal" type="date" name="tanggal" class="inp" value="{{ old('tanggal', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                </div>
                <div>
                    <label for="asal" class="font-bold">Dari gudang <span class="text-[#B42318]">*</span></label>
                    <select id="asal" name="gudang_asal_id" class="inp" x-model="asal" @change="reset()" required>
                        @foreach ($gudang as $g)<option value="{{ $g->id }}">{{ $g->nama }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="tujuan" class="font-bold">Ke gudang <span class="text-[#B42318]">*</span></label>
                    <select id="tujuan" name="gudang_tujuan_id" class="inp" required>
                        @foreach ($gudang as $g)<option value="{{ $g->id }}" x-show="asal !== '{{ $g->id }}'" @selected(old('gudang_tujuan_id') === $g->id)>{{ $g->nama }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="catatan" class="font-bold">Catatan</label>
                    <input id="catatan" name="catatan" class="inp" maxlength="1000" value="{{ old('catatan') }}">
                </div>
            </div>
        </div>

        <div class="rounded-lg border border-[#D9DFE5] bg-white p-5">
            <div class="mb-3 flex items-center">
                <h2 class="m-0 text-[18px] font-semibold">Barang yang dipindahkan</h2>
                <button type="button" class="btn ml-auto" @click="tambah()"><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Barang</button>
            </div>
            <p class="muted mt-0 text-[13px]" x-show="!tersedia().length">Gudang asal belum punya stok. Catat penerimaan barang atau stock opname lebih dulu.</p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px] text-left text-[13.5px]">
                    <thead class="bg-[#F7F8FA]"><tr><th class="px-2 py-2">Barang</th><th class="px-2 py-2 w-[260px]">Batch (stok tersedia)</th><th class="px-2 py-2 w-[110px]">Jumlah</th><th class="px-2 py-2 w-[130px]">Satuan</th><th class="w-10"></th></tr></thead>
                    <tbody>
                        <template x-for="(b, i) in baris" :key="b.k">
                            <tr class="border-t border-[#EDF0F2] align-top">
                                <td class="px-2 py-2">
                                    <select :name="`item[${i}][obat_id]`" x-barang="{ opsi: daftarObat(), baris: b }" @change="b.batch = ''" required aria-label="Barang"></select>
                                </td>
                                <td class="px-2 py-2">
                                    <select class="inp" :name="`item[${i}][batch]`" x-model="b.batch" aria-label="Batch" required>
                                        <option value="" disabled>— Pilih batch —</option>
                                        <template x-for="s in batchObat(b.obat_id)" :key="s.batch"><option :value="s.batch" x-text="label(s)"></option></template>
                                    </select>
                                </td>
                                <td class="px-2 py-2">
                                    <input class="inp" type="number" min="1" :max="maks(b)" :name="`item[${i}][jumlah]`" x-model="b.jumlah" required aria-label="Jumlah">
                                    <div class="muted mt-1 text-[12px]" x-show="sel(b)" x-text="`Maks ${maks(b)}`"></div>
                                </td>
                                <td class="px-2 py-2">
                                    <select class="inp" :name="`item[${i}][satuan]`" x-model="b.satuan" aria-label="Satuan">
                                        <option value="kecil" x-text="o(b)?.kecil || 'Satuan terkecil'"></option>
                                        <option value="besar" x-text="o(b)?.besar || 'Satuan terbesar'"></option>
                                    </select>
                                </td>
                                <td class="px-2 py-2"><button type="button" class="btn sm d" aria-label="Hapus baris" @click="hapus(i)" :disabled="baris.length === 1">&times;</button></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <p class="muted mt-3 mb-0 text-[13px]">Pilih barang, lalu batch yang akan dipindahkan. Batch dan tanggal kedaluwarsa ikut tercatat di gudang tujuan. Untuk memindahkan satu barang dari beberapa batch, tambahkan satu baris per batch.</p>
        </div>

        <div class="flex gap-3">
            <button class="btn p" :disabled="sibuk"><i class="fa-solid fa-right-left" aria-hidden="true"></i> Simpan Mutasi</button>
            <a class="btn" href="{{ route('farmasi.mutasi') }}">Batal</a>
        </div>
    </form>
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('mutasi', ({ obat, stok, asal, item }) => ({
                obat, stok, asal: asal || '', sibuk: false, n: 0, baris: [],
                init() { (item.length ? item : [{}]).forEach((b) => this.tambah(b)); },
                tambah(b = {}) { this.baris.push({ k: this.n++, obat_id: b.obat_id || '', batch: b.batch ?? '', jumlah: b.jumlah || '', satuan: b.satuan || 'kecil' }); },
                hapus(i) { this.baris.length > 1 && this.baris.splice(i, 1); },
                reset() { this.baris = []; this.tambah(); },
                tersedia() { return this.stok.filter((s) => s.gudang_id === this.asal); },
                daftarObat() { const id = new Set(this.tersedia().map((s) => s.obat_id)); return this.obat.filter((o) => id.has(o.id)); },
                batchObat(obatId) { return this.tersedia().filter((s) => s.obat_id === obatId); },
                label(s) { return `${s.batch || 'Tanpa batch'}${s.kadaluarsa ? ' · ED ' + s.kadaluarsa : ''} · stok ${s.stok}`; },
                o(b) { return this.obat.find((x) => x.id === b.obat_id); },
                sel(b) { return this.batchObat(b.obat_id).find((s) => s.batch === b.batch); },
                maks(b) { const s = this.sel(b), o = this.o(b); return s && o ? Math.floor(s.stok / (b.satuan === 'besar' ? o.isi : 1)) : ''; },
            }));
        });
    </script>
</x-layouts.farmasi>
