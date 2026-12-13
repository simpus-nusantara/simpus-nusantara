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
