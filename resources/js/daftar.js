/** Halaman daftar master: pilihan baris, modal tambah/ubah, dan konfirmasi hapus. */
export default ({ baris, kosong, url, buka, vals }) => ({
    pilih: [],
    modal: null,
    konfirmasi: null,
    vals: { ...kosong },
    url,
    init() {
        if (!buka) return;
        // Buka kembali setelah validasi gagal atau "Simpan & Baru".
        this.modal = buka === 'baru' ? { id: null } : (baris.find((b) => b.id === buka) ?? null);
        this.vals = { ...(this.modal?.vals ?? kosong), ...vals };
    },
    baru() {
        this.vals = { ...kosong };
        this.modal = { id: null };
    },
    ubah(id) {
        this.modal = baris.find((b) => b.id === id);
        this.vals = { ...this.modal.vals };
    },
    hapus(ids) {
        const dipilih = baris.filter((b) => ids.includes(b.id));
        this.konfirmasi = { ids: dipilih.map((b) => b.id), semuaDipakai: dipilih.every((b) => b.dipakai), adaDipakai: dipilih.some((b) => b.dipakai) };
    },
    semua(dicentang) {
        this.pilih = dicentang ? baris.map((b) => b.id) : [];
    },
});

/** Isian password di modal: tombol mata, dan password tersimpan diambil hanya saat diminta. */
export const sandi = (nama, pola, tanda) => ({
    tampak: false,
    asli: null,
    init() {
        this.$watch('modal', () => {
            this.tampak = false;
            this.asli = null;
        });
    },
    kosongkan() {
        if (this.vals[nama] === tanda) this.vals[nama] = '';
    },
    pulihkan() {
        if (this.vals[nama] === '' && this.modal?.vals?.[nama] === tanda) this.vals[nama] = tanda;
    },
    async lihat() {
        if (this.tampak) {
            if (this.asli !== null && this.vals[nama] === this.asli) this.vals[nama] = tanda;
            this.tampak = false;
            this.asli = null;
            return;
        }
        if (this.vals[nama] === tanda) {
            const id = this.modal.id;
            const r = await fetch(pola.replace('__id__', id), { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
            if (!r.ok || this.modal?.id !== id) return;
            this.asli = this.vals[nama] = (await r.json()).nilai;
        }
        this.tampak = true;
    },
});
