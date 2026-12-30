/** Daftar surat keterangan pada satu kunjungan: tambah, ubah, dan hapus lewat modal. Langsung tersimpan ke server. */
export default ({ surat, urlSimpan, bawaan }) => ({
    surat,
    buka: false,
    asal: null,
    f: {},
    galat: '',
    sibuk: false,
    tambah() {
        this.asal = null;
        this.f = { ...bawaan, jenis: 'sehat' };
        this.galat = '';
        this.buka = true;
    },
    ubah(s) {
        this.asal = s;
        this.f = { ...bawaan, ...s.isi, jenis: s.jenis, nakes_id: s.nakes_id };
        this.galat = '';
        this.buka = true;
    },
    async minta(url, method, badan) {
        const r = await fetch(url, {
            method,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: badan && JSON.stringify(badan),
        });
        const data = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(data.message ?? 'Gagal menyimpan. Muat ulang halaman lalu coba lagi.');
        return data;
    },
    async kirim() {
        if (this.sibuk) return;
        this.sibuk = true;
        this.galat = '';
        try {
            const baris = await this.minta(this.asal?.url ?? urlSimpan, this.asal ? 'PUT' : 'POST', this.f);
            const i = this.surat.findIndex((s) => s.id === baris.id);
            i < 0 ? this.surat.push(baris) : this.surat.splice(i, 1, baris);
            this.buka = false;
        } catch (e) {
            this.galat = e.message;
        }
        this.sibuk = false;
    },
    async hapus(s) {
        if (!confirm(`Hapus ${s.judul} nomor ${s.nomor}?`)) return;
        try {
            await this.minta(s.url, 'DELETE');
            this.surat = this.surat.filter((x) => x.id !== s.id);
        } catch (e) {
            alert(e.message);
        }
    },
});
