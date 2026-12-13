/** Rujuk internal pada form pemeriksaan: kirim lewat fetch agar isian pemeriksaan yang belum disimpan tidak hilang. */
export default ({ poli, jadwal, tanggal, url, terkirim }) => ({
    poli,
    terkirim,
    poliId: '',
    nakesId: '',
    catatan: '',
    buka: false,
    kirim: false,
    pesan: '',
    sukses: '',
    // Dokter ditampilkan sesuai jadwal praktik pada poli tujuan dan hari kunjungan.
    dokter() {
        const hari = new Date(`${tanggal}T00:00:00`).getDay() || 7;
        const hasil = new Map();
        jadwal.filter((j) => j.poli_id === this.poliId && Number(j.hari) === hari).forEach((j) => {
            const sesi = `${j.mulai}–${j.selesai}`;
            const ada = hasil.get(j.nakes_id);
            hasil.set(j.nakes_id, { id: j.nakes_id, nama: j.nama, jam: ada ? `${ada.jam}, ${sesi}` : sesi });
        });
        return [...hasil.values()];
    },
    async rujuk() {
        this.kirim = true;
        this.pesan = '';
        this.sukses = '';
        try {
            const r = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
                body: JSON.stringify({ poli_id: this.poliId, nakes_id: this.nakesId || null, catatan: this.catatan || null }),
            });
            const d = await r.json().catch(() => ({}));
            if (!r.ok) {
                this.pesan = Object.values(d.errors ?? {})[0]?.[0] ?? d.message ?? 'Rujukan gagal dikirim.';
                return;
            }
            this.terkirim.push(d.rujukan);
            this.sukses = `Pasien dirujuk ke ${d.rujukan.poli}, nomor antrean ${d.rujukan.no_antrean}.`;
            this.poliId = this.nakesId = this.catatan = '';
            this.buka = false;
        } catch {
            this.pesan = 'Rujukan gagal dikirim: koneksi bermasalah.';
        } finally {
            this.kirim = false;
        }
    },
});
