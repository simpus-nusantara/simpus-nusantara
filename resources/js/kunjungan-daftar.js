import { bacakan } from './suara';

/** Daftar kunjungan: modal detail, resep, pembayaran, dan panggil antrean. */
export default (suaraPetugas = true) => ({
    ubah: null,
    resep: null,
    bayar: null,
    metode: 'Tunai',
    diterima: '',
    memanggil: null,
    // Kirim panggilan ke server (layar ruang tunggu menampilkannya), lalu bacakan di peramban ini.
    async panggil(id, url, nomor, poli, nama) {
        if (this.memanggil) return;
        this.memanggil = id;
        // Suara dibunyikan langsung dari klik agar tidak diblokir peramban.
        if (suaraPetugas) bacakan(nomor, poli, nama);
        try {
            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            const r = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token } });
            if (!r.ok) {
                window.speechSynthesis?.cancel();
                const d = await r.json().catch(() => ({}));
                alert(d.message ?? 'Panggilan gagal dikirim. Muat ulang daftar lalu coba lagi.');
            }
        } catch {
            window.speechSynthesis?.cancel();
            alert('Panggilan gagal dikirim: koneksi bermasalah.');
        }
        setTimeout(() => (this.memanggil = null), 2500);
    },
});
