/** Form kunjungan: satu registrasi bisa ke beberapa poli; dokter mengikuti jadwal poli pada hari itu. */
export default ({ poli, jadwal, nama, vals, items }) => ({
    ...vals,
    items: items.length ? items : [{ poli_id: '', nakes_id: '' }],
    init() {
        // Opsi select baru ada setelah template dirender, jadi nilainya dipasang ulang.
        const awal = this.items.map((i) => ({ ...i }));
        this.$nextTick(() => (this.items = awal.map((i) => ({ ...i, poli_id: i.poli_id || this.daftarPoli(i)[0]?.id || '' }))));
    },
    // Poli yang belum diklasifikasi tampil di kedua jenis; poli yang sudah dipilih di baris lain tidak ditawarkan lagi.
    daftarPoli(item) {
        const jenis = this.jenis === 'Kunjungan Sehat' ? 'Poli Sehat' : 'Poli Sakit';
        const dipakai = this.items.filter((i) => i !== item).map((i) => i.poli_id);
        return poli.filter((p) => (!p.jenis_poli || p.jenis_poli === jenis) && !dipakai.includes(p.id));
    },
    gantiJenis() {
        this.items.forEach((i) => {
            if (!this.daftarPoli(i).some((p) => p.id === i.poli_id)) i.poli_id = this.daftarPoli(i)[0]?.id ?? '';
        });
    },
    tambah() {
        const baru = { poli_id: '', nakes_id: '' };
        baru.poli_id = this.daftarPoli(baru)[0]?.id ?? '';
        this.items.push(baru);
    },
    hapus(i) {
        this.items.length > 1 && this.items.splice(i, 1);
    },
    bisaTambah() {
        return this.items.length < 6 && this.daftarPoli({}).length > 0;
    },
    dokter(item) {
        if (!this.tanggal || !item.poli_id) return [];
        const hari = new Date(`${this.tanggal}T00:00:00`).getDay() || 7;
        const hasil = new Map();
        jadwal.filter((j) => j.poli_id === item.poli_id && Number(j.hari) === hari).forEach((j) => {
            const sesi = `${j.mulai}–${j.selesai}`;
            const ada = hasil.get(j.nakes_id);
            hasil.set(j.nakes_id, { id: j.nakes_id, nama: j.nama, jam: ada ? `${ada.jam}, ${sesi}` : sesi });
        });
        return [...hasil.values()];
    },
    namaPoli(item) {
        return poli.find((p) => p.id === item.poli_id)?.nama ?? '—';
    },
    namaDokter(item) {
        return this.dokter(item).find((d) => d.id === item.nakes_id)?.nama ?? 'Tidak ditentukan';
    },
    gantiHubungan() {
        this.pj_nama = this.pj_hubungan === 'Pasien Sendiri' ? nama : this.pj_nama === nama ? '' : this.pj_nama;
    },
});
