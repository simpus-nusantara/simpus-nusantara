/** Uji koneksi integrasi tanpa memuat ulang halaman. */
export default (url) => ({
    buka: false,
    muat: false,
    judul: '',
    langkah: [],
    galat: '',
    async uji() {
        if (this.muat) return;
        Object.assign(this, { buka: true, muat: true, judul: '', langkah: [], galat: '' });
        try {
            const r = await fetch(url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
            });
            const j = await r.json().catch(() => ({}));
            if (!r.ok) {
                this.galat = r.status === 419 ? 'Sesi berakhir. Muat ulang halaman lalu coba lagi.' : j.message || 'Gagal menguji koneksi.';
            } else {
                Object.assign(this, { judul: j.judul, langkah: j.langkah });
            }
        } catch {
            this.galat = 'Tidak dapat terhubung ke server.';
        }
        this.muat = false;
    },
    semua() {
        return this.langkah.length > 0 && this.langkah.every((l) => l.ok);
    },
});
