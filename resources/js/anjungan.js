/** Anjungan mandiri: papan angka layar sentuh. */
export const papanAngka = () => ({
    nomor: '',
    tekan(angka) {
        if (this.nomor.length < 16) this.nomor += angka;
    },
    hapus() {
        this.nomor = this.nomor.slice(0, -1);
    },
});

/** Kembali ke halaman awal bila tidak disentuh, agar data pasien tidak tertinggal di layar. */
export const diam = (url, detik) => ({
    init() {
        let waktu;
        const ulang = () => {
            clearTimeout(waktu);
            waktu = setTimeout(() => window.location.replace(url), detik * 1000);
        };
        ['pointerdown', 'keydown', 'input'].forEach((e) => window.addEventListener(e, ulang));
        ulang();
    },
});

/** Cetak tiket setelah halaman dan hurufnya selesai dimuat. */
export const cetakOtomatis = (aktif) => ({
    async init() {
        if (!aktif) return;
        await document.fonts.ready;
        window.print();
    },
});
