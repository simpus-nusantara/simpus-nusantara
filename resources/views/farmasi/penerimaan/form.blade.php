<x-layouts.farmasi title="Terima Barang — Farmasi & Stok" halaman="Penerimaan Barang">
    <x-pesan />
    <form method="POST" action="{{ route('farmasi.penerimaan.store') }}" class="flex flex-col gap-4 p-6"
        x-data="penerimaan(@js(['obat' => $obat, 'item' => old('item', [])]))" @submit="sibuk = true">
        @csrf
        <div class="rounded-lg border border-[#D9DFE5] bg-white p-5">
            <h1 class="mt-0 mb-4 text-[18px] font-semibold">Data Penerimaan</h1>
            <div class="grid gap-4 md:grid-cols-3">
                <div>
                    <label for="tanggal" class="font-bold">Tanggal terima <span class="text-[#B42318]">*</span></label>
                    <input id="tanggal" type="date" name="tanggal" class="inp" value="{{ old('tanggal', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                </div>
                <div>
                    <label for="jenis" class="font-bold">Jenis penerimaan <span class="text-[#B42318]">*</span></label>
                    <select id="jenis" name="jenis" class="inp" required>
                        @foreach (\App\Models\Penerimaan::JENIS as $k => $label)
                            <option value="{{ $k }}" @selected(old('jenis', 'pembelian') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="gudang_id" class="font-bold">Disimpan ke gudang <span class="text-[#B42318]">*</span></label>
                    <select id="gudang_id" name="gudang_id" class="inp" required>
                        @foreach ($gudang as $g)
                            <option value="{{ $g->id }}" @selected(old('gudang_id') === $g->id)>{{ $g->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="sumber" class="font-bold">Pemasok / pengirim</label>
                    <input id="sumber" name="sumber" class="inp" maxlength="150" value="{{ old('sumber') }}" placeholder="mis. PT Kimia Farma, Dinkes Kab. Bogor">
                </div>
                <div>
                    <label for="no_dokumen" class="font-bold">No. dokumen (faktur / BAST)</label>
                    <input id="no_dokumen" name="no_dokumen" class="inp" maxlength="80" value="{{ old('no_dokumen') }}">
                </div>
                <div>
                    <label for="catatan" class="font-bold">Catatan</label>
                    <input id="catatan" name="catatan" class="inp" maxlength="1000" value="{{ old('catatan') }}">
                </div>
            </div>
        </div>

        <div class="rounded-lg border border-[#D9DFE5] bg-white p-5">
            <div class="mb-3 flex items-center">
                <h2 class="m-0 text-[18px] font-semibold">Barang yang diterima</h2>
                <button type="button" class="btn ml-auto" @click="tambah()"><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Barang</button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[960px] text-left text-[13.5px]">
                    <thead class="bg-[#F7F8FA]"><tr>
                        <th class="px-2 py-2">Barang</th><th class="px-2 py-2 w-[110px]">Jumlah</th><th class="px-2 py-2 w-[130px]">Satuan</th>
                        <th class="px-2 py-2 w-[140px]">Batch</th><th class="px-2 py-2 w-[160px]">Kedaluwarsa</th><th class="px-2 py-2 w-[130px]">Harga satuan (Rp)</th><th class="w-10"></th>
                    </tr></thead>
                    <tbody>
                        <template x-for="(b, i) in baris" :key="b.k">
                            <tr class="border-t border-[#EDF0F2] align-top">
                                <td class="px-2 py-2">
                                    <select :name="`item[${i}][obat_id]`" x-barang="{ opsi: obat, baris: b }" required aria-label="Barang"></select>
                                    <div class="muted mt-1 text-[12px]" x-show="cari(b)" x-text="cari(b) && (cari(b).tipe + ' · 1 ' + cari(b).besar + ' = ' + cari(b).isi + ' ' + cari(b).kecil)"></div>
                                </td>
                                <td class="px-2 py-2"><input class="inp" type="number" min="1" max="1000000" :name="`item[${i}][jumlah]`" x-model="b.jumlah" required aria-label="Jumlah"></td>
                                <td class="px-2 py-2">
                                    <select class="inp" :name="`item[${i}][satuan]`" x-model="b.satuan" aria-label="Satuan">
                                        <option value="kecil" x-text="cari(b)?.kecil || 'Satuan terkecil'"></option>
                                        <option value="besar" x-text="cari(b)?.besar || 'Satuan terbesar'"></option>
                                    </select>
                                    <div class="muted mt-1 text-[12px]" x-show="cari(b) && b.satuan === 'besar' && b.jumlah" x-text="cari(b) ? `= ${b.jumlah * cari(b).isi} ${cari(b).kecil}` : ''"></div>
                                </td>
                                <td class="px-2 py-2"><input class="inp" maxlength="50" :name="`item[${i}][batch]`" x-model="b.batch" :required="wajib(b)" aria-label="Batch" placeholder="No. batch"></td>
                                <td class="px-2 py-2"><input class="inp" type="date" :min="besok" :name="`item[${i}][kadaluarsa]`" x-model="b.kadaluarsa" :required="wajib(b)" aria-label="Tanggal kedaluwarsa"></td>
                                <td class="px-2 py-2"><input class="inp" type="number" min="0" :name="`item[${i}][harga]`" x-model="b.harga" aria-label="Harga satuan" placeholder="opsional"></td>
                                <td class="px-2 py-2"><button type="button" class="btn sm d" aria-label="Hapus baris" @click="hapus(i)" :disabled="baris.length === 1">&times;</button></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <p class="muted mt-3 mb-0 text-[13px]">Batch dan tanggal kedaluwarsa wajib untuk obat; untuk BHP boleh dikosongkan. Jumlah dalam satuan besar otomatis dikonversi ke satuan terkecil saat masuk stok.</p>
        </div>

        <div class="flex gap-3">
            <button class="btn p" :disabled="sibuk"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan &amp; Tambah Stok</button>
            <a class="btn" href="{{ route('farmasi.penerimaan') }}">Batal</a>
        </div>
    </form>
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('penerimaan', ({ obat, item }) => ({
                obat, sibuk: false, n: 0,
                besok: new Date(Date.now() + 864e5).toISOString().slice(0, 10),
                baris: [],
                init() { (item.length ? item : [{}]).forEach((b) => this.tambah(b)); },
                tambah(b = {}) { this.baris.push({ k: this.n++, obat_id: b.obat_id || '', jumlah: b.jumlah || '', satuan: b.satuan || 'kecil', batch: b.batch || '', kadaluarsa: b.kadaluarsa || '', harga: b.harga || '' }); },
                hapus(i) { this.baris.length > 1 && this.baris.splice(i, 1); },
                cari(b) { return this.obat.find((o) => o.id === b.obat_id); },
                wajib(b) { return this.cari(b)?.tipe === 'Obat'; },
            }));
        });
    </script>
</x-layouts.farmasi>
