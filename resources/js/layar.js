import { bacakan } from './suara';

/** Memuat ulang antrean tiap 5 detik. */
export default (url) => ({
    dipanggil: null,
    poli: [],
    putus: false,
    sudahMuat: false,
    jam: '',
    async init() {
        const detik = () => (this.jam = new Date().toLocaleTimeString('id-ID'));
        detik();
        setInterval(detik, 1000);
        await this.segar();
    },
    async segar() {
        await this.muat();
        setTimeout(() => this.segar(), 5000);
    },
    async muat() {
        try {
            const respons = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!respons.ok) throw new Error(respons.status);
            const data = await respons.json();
            const baru = data.dipanggil;
            // Membacakan hanya bila panggilan berganti setelah muatan pertama (panggilan ulang punya waktu baru).
            if (this.sudahMuat && baru && baru.waktu !== this.dipanggil?.waktu) bacakan(baru.nomor, baru.poli);
            this.sudahMuat = true;
            this.dipanggil = baru;
            this.poli = data.poli;
            this.putus = false;
        } catch {
            this.putus = true;
        }
    },
});
