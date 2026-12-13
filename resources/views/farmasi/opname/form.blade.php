<x-layouts.farmasi title="Opname Baru — Farmasi & Stok" halaman="Stock Opname">
    <x-pesan />
    <form method="POST" action="{{ route('farmasi.opname.store') }}" class="flex flex-col gap-4 p-6"
        x-data="opname(@js(['obat' => $obat, 'stok' => $stok, 'gudang' => old('gudang_id', $gudang->first()?->id), 'item' => old('item', [])]))" @submit="sibuk = true">
        @csrf
        <div class="rounded-lg border border-[#D9DFE5] bg-white p-5">
            <h1 class="mt-0 mb-4 text-[18px] font-semibold">Data Stock Opname</h1>
            <div class="grid gap-4 md:grid-cols-3">
                <div>
                    <label for="tanggal" class="font-bold">Tanggal opname <span class="text-[#B42318]">*</span></label>
                    <input id="tanggal" type="date" name="tanggal" class="inp" value="{{ old('tanggal', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                </div>
                <div>
                    <label for="gudang_id" class="font-bold">Gudang <span class="text-[#B42318]">*</span></label>
                    <select id="gudang_id" name="gudang_id" class="inp" x-model="gudang" @change="muat()" required>
                        @foreach ($gudang as $g)<option value="{{ $g->id }}">{{ $g->nama }}</option>@endforeach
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
                <h2 class="m-0 text-[18px] font-semibold">Hasil hitung fisik</h2>
                <button type="button" class="btn ml-auto" @click="tambah()"><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Barang Ditemukan</button>
            </div>
            <p class="muted mt-0 text-[13px]">Isi <b>stok fisik</b> hasil hitung di setiap baris. Baris yang dikosongkan tidak dapat disimpan; isi sama dengan stok sistem bila sesuai. Setelah disimpan, stok sistem diganti dengan stok fisik.</p>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[960px] text-left text-[13.5px]">
                    <thead class="bg-[#F7F8FA]"><tr><th class="px-2 py-2">Barang</th><th class="px-2 py-2 w-[150px]">Batch</th><th class="px-2 py-2 w-[160px]">Kedaluwarsa</th><th class="px-2 py-2 w-[100px] text-right">Stok sistem</th><th class="px-2 py-2 w-[120px]">Stok fisik</th><th class="px-2 py-2 w-[90px] text-right">Selisih</th><th class="px-2 py-2">Keterangan</th><th class="w-10"></th></tr></thead>
                    <tbody>
                        <template x-for="(b, i) in baris" :key="b.k">
                            <tr class="border-t border-[#EDF0F2] align-top" :class="selisih(b) !== 0 && b.fisik !== '' ? 'bg-[#FFF6E5]' : ''">
                                <td class="px-2 py-2">
                                    <template x-if="b.sistem !== null">
                                        <div><input type="hidden" :name="`item[${i}][obat_id]`" :value="b.obat_id"><b x-text="nama(b.obat_id)"></b> <span class="muted" x-text="'(' + satuan(b.obat_id) + ')'"></span></div>
                                    </template>
                                    <template x-if="b.sistem === null">
                                        <select :name="`item[${i}][obat_id]`" x-barang="{ opsi: obat, baris: b }" required aria-label="Barang"></select>
                                    </template>
                                </td>
                                <td class="px-2 py-2">
                                    <template x-if="b.sistem !== null"><div><input type="hidden" :name="`item[${i}][batch]`" :value="b.batch"><span x-text="b.batch || 'Tanpa batch'"></span></div></template>
                                    <template x-if="b.sistem === null"><input class="inp" maxlength="50" :name="`item[${i}][batch]`" x-model="b.batch" aria-label="Batch" placeholder="kosong = tanpa batch"></template>
                                </td>
                                <td class="px-2 py-2">
                                    <template x-if="b.sistem !== null"><div><input type="hidden" :name="`item[${i}][kadaluarsa]`" :value="b.kadaluarsa"><span x-text="b.kadaluarsa || '—'"></span></div></template>
                                    <template x-if="b.sistem === null"><input class="inp" type="date" :name="`item[${i}][kadaluarsa]`" x-model="b.kadaluarsa" aria-label="Kedaluwarsa"></template>
                                </td>
                                <td class="px-2 py-2 text-right" x-text="b.sistem ?? 0"></td>
                                <td class="px-2 py-2"><input class="inp" type="number" min="0" :name="`item[${i}][fisik]`" x-model="b.fisik" required aria-label="Stok fisik"></td>
                                <td class="px-2 py-2 text-right font-bold" x-text="b.fisik === '' ? '' : (selisih(b) > 0 ? '+' : '') + selisih(b)"></td>
                                <td class="px-2 py-2"><input class="inp" maxlength="200" :name="`item[${i}][keterangan]`" x-model="b.keterangan" aria-label="Keterangan" placeholder="mis. rusak, hilang"></td>
                                <td class="px-2 py-2"><button type="button" class="btn sm d" aria-label="Hapus baris" x-show="b.sistem === null" @click="baris.splice(i, 1)">&times;</button></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <p class="muted mt-3 mb-0" x-show="!baris.length">Gudang ini belum punya stok. Gunakan <b>Tambah Barang Ditemukan</b> untuk mencatat stok awal.</p>
        </div>

        <div class="flex gap-3">
            <button class="btn p" :disabled="sibuk || !baris.length"><i class="fa-solid fa-clipboard-check" aria-hidden="true"></i> Simpan &amp; Sesuaikan Stok</button>
            <a class="btn" href="{{ route('farmasi.opname') }}">Batal</a>
        </div>
    </form>
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('opname', ({ obat, stok, gudang, item }) => ({
                obat, stok, gudang: gudang || '', sibuk: false, n: 0, baris: [],
                init() { item.length ? item.forEach((b) => this.baris.push({ k: this.n++, sistem: b.sistem ?? null, obat_id: b.obat_id, batch: b.batch ?? '', kadaluarsa: b.kadaluarsa ?? '', fisik: b.fisik ?? '', keterangan: b.keterangan ?? '' })) : this.muat(); },
                muat() { this.baris = this.stok.filter((s) => s.gudang_id === this.gudang).map((s) => ({ k: this.n++, sistem: s.stok, obat_id: s.obat_id, batch: s.batch, kadaluarsa: s.kadaluarsa || '', fisik: s.stok, keterangan: '' })); },
                tambah() { this.baris.push({ k: this.n++, sistem: null, obat_id: '', batch: '', kadaluarsa: '', fisik: '', keterangan: '' }); },
                nama(id) { return this.obat.find((o) => o.id === id)?.nama || ''; },
                satuan(id) { return this.obat.find((o) => o.id === id)?.kecil || ''; },
                selisih(b) { return (parseInt(b.fisik) || 0) - (b.sistem ?? 0); },
            }));
        });
    </script>
</x-layouts.farmasi>
