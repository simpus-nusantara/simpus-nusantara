import { bacakan, bel, siapkanSuara } from './suara';

const kunci = (p) => `${p.nomor}|${p.poli}|${p.waktu}`;

/**
 * Membacakan panggilan baru secara bergiliran. Reverb memberi tahu seketika; bila tidak tersambung,
 * antrean diperiksa tiap 3 detik.
 */
export default (url, reverb) => ({
    tersambung: false,
    terakhir: null,
    aktif: null,
    giliran: [],
    sudahDiterima: null,
    membacakan: false,
    suaraAktif: false,
    // Diisi dari server sesuai pengaturan puskesmas.
    suaraDiLayar: false,
    poli: [],
    putus: false,
    jam: '',
    /** Yang tampil besar: panggilan yang sedang dibacakan, atau panggilan terakhir. */
    get utama() {
        return this.aktif ?? this.terakhir;
    },
    async init() {
        const detik = () => (this.jam = new Date().toLocaleTimeString('id-ID'));
        detik();
        setInterval(detik, 1000);
        await this.segar();
        await this.sambung();
    },
    async sambung() {
        if (!reverb) return;
        const [{ default: Echo }, { default: Pusher }] = await Promise.all([import('laravel-echo'), import('pusher-js')]);
        const echo = new Echo({
            broadcaster: 'reverb',
            Pusher,
            key: reverb.key,
            wsHost: reverb.host || window.location.hostname,
            wsPort: reverb.port,
            wssPort: reverb.port,
            forceTLS: reverb.scheme === 'https',
            enabledTransports: ['ws', 'wss'],
        });
        echo.channel(reverb.saluran).listen('.panggilan', () => this.muat());
        echo.connector.pusher.connection.bind('state_change', ({ current }) => {
            this.tersambung = current === 'connected';
            // Panggilan selama terputus langsung disusulkan.
            if (this.tersambung) this.muat();
        });
    },
    async aktifkanSuara() {
        await siapkanSuara();
        this.suaraAktif = true;
        await bel();
    },
    async segar() {
        await this.muat();
        // Saat tersambung, pemeriksaan berkala tinggal untuk jumlah menunggu.
        setTimeout(() => this.segar(), this.tersambung ? 15000 : 3000);
    },
    async muat() {
        try {
            const respons = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!respons.ok) throw new Error(respons.status);
            const data = await respons.json();
            // Muatan pertama tidak dibacakan; panggilan ulang punya waktu baru sehingga dibacakan lagi.
            const baru = this.sudahDiterima ? data.panggilan.filter((p) => !this.sudahDiterima.has(kunci(p))) : [];
            this.sudahDiterima ??= new Set();
            data.panggilan.forEach((p) => this.sudahDiterima.add(kunci(p)));
            this.giliran.push(...baru);
            this.suaraDiLayar = data.suara;
            this.terakhir = data.dipanggil;
            this.poli = data.poli;
            this.putus = false;
            this.umumkan();
        } catch {
            this.putus = true;
        }
    },
    async umumkan() {
        if (this.membacakan) return;
        this.membacakan = true;
        while (this.giliran.length) {
            this.aktif = this.giliran.shift();
            const mulai = Date.now();
            if (this.suaraAktif && this.suaraDiLayar) {
                await bel();
                await bacakan(this.aktif.nomor, this.aktif.poli, this.aktif.nama);
            }
            // Nama tetap terbaca di layar walau suara mati atau sangat singkat.
            await new Promise((selesai) => setTimeout(selesai, Math.max(0, 6000 - (Date.now() - mulai))));
        }
        this.aktif = null;
        this.membacakan = false;
    },
});
