/** Kelengkapan data di form pasien. Validasi resmi tetap di server. */
const KOLOM_ALPINE = ['nik', 'nama', 'tempat_lahir', 'tgl_lahir', 'alamat', 'no_kk'];
const NIK_KOSONG = '0000000000000000';

export default (awal, url = {}) => ({
    ...awal,
    otomatis: {},
    urutan: { bpjs: 0, ss: 0 },
    timer: {},
    nikLama: awal.nik,
    wilayahLengkap: Boolean(awal.wilayah),
    tanpaNik: awal.nik === '0000000000000000',
    aturNik() {
        this.nik = this.tanpaNik ? '0000000000000000' : '';
    },
    cekWilayah(form) {
        this.wilayahLengkap = (form.querySelector('[name=wilayah_kode]')?.value.length ?? 0) >= 10;
    },
    identitas() {
        return /^\d{16}$/.test(this.nik) && Boolean(this.nama.trim() && this.tempat_lahir.trim() && this.tgl_lahir);
    },
    domisili() {
        return Boolean(this.alamat.trim()) && this.wilayahLengkap;
    },
    kk() {
        return /^\d{16}$/.test(this.no_kk);
    },
    terisi() {
        return [this.identitas(), this.domisili()].filter(Boolean).length;
    },

    form() {
        return this.$el.closest('form');
    },
    ambil(nama) {
        return KOLOM_ALPINE.includes(nama) ? this[nama] : (this.form().elements[nama]?.value ?? '');
    },
    /** Isi satu kolom form; yang bukan state Alpine diisi lewat elemennya (radio dipilih menurut nilainya). */
    isi(nama, nilai) {
        if (KOLOM_ALPINE.includes(nama)) {
            this[nama] = nilai;
        } else {
            const el = this.form().elements[nama];
            if (!el) return;
            if (el instanceof RadioNodeList) el.value = nilai;
            else el.value = nilai;
        }
        this.otomatis[nama] = nilai;
    },
    /** Kolom hasil isi-otomatis yang belum diubah petugas dikosongkan lagi saat NIK berganti. */
    lepasOtomatis() {
        Object.entries(this.otomatis).forEach(([n, nilai]) => this.ambil(n) === nilai && this.isi(n, ''));
        this.otomatis = {};
    },
    tunda(kunci, fn, ms) {
        clearTimeout(this.timer[kunci]);
        this.timer[kunci] = setTimeout(fn, ms);
    },
    async minta(rute, query) {
        const r = await fetch(`${rute}?${new URLSearchParams(query)}`, { headers: { Accept: 'application/json' } }).catch(() => null);
        return r ? { ok: r.ok, data: await r.json().catch(() => ({})) } : { ok: false, data: { pesan: 'Tidak dapat terhubung ke server.' } };
    },

    /** Dipanggil setiap petugas mengetik; pencarian menunggu input berhenti sebentar. */
    berubah(e) {
        const n = e.target.name;
        if (n === 'nik') {
            if (this.nik !== this.nikLama) this.lepasOtomatis();
            this.nikLama = this.nik;
            this.cariBpjs('nik', this.nik.trim());
        }
        if (n === 'no_bpjs') this.cariBpjs('noka', e.target.value.trim());
        if (['nik', 'nama', 'jk', 'tgl_lahir'].includes(n)) this.cariSatuSehat();
    },

    cariBpjs(oleh, nilai) {
        const panjang = oleh === 'nik' ? 16 : 13;
        if (!url.bpjs || !new RegExp(`^\\d{${panjang}}$`).test(nilai) || nilai === NIK_KOSONG || this.tanpaNik) return;
        this.tunda('bpjs', async () => {
            const seq = ++this.urutan.bpjs;
            const { ok, data } = await this.minta(url.bpjs, { oleh, nilai });
            const sekarang = oleh === 'nik' ? this.nik.trim() : this.ambil('no_bpjs').trim();
            if (seq !== this.urutan.bpjs || sekarang !== nilai) return;
            if (!ok || !data.ditemukan) return;
            Object.entries(data.paksa).forEach(([k, v]) => this.isi(k, v));
            Object.entries(data.isi).forEach(([k, v]) => !String(this.ambil(k)).trim() && this.isi(k, v));
            this.nikLama = this.nik;
            this.cariSatuSehat(); // nama/tgl lahir/JK dari BPJS dipakai mencari di SatuSehat
        }, 350);
    },

    cariSatuSehat() {
        if (!url.satusehat) return;
        const nik = this.nik.trim();
        const kriteria = { nama: this.nama.trim(), tgl_lahir: this.tgl_lahir, jk: this.ambil('jk') };
        const lewatNik = /^\d{16}$/.test(nik) && nik !== NIK_KOSONG && !this.tanpaNik;
        if (!lewatNik && (kriteria.nama.length < 3 || !kriteria.tgl_lahir || !kriteria.jk)) return;
        this.tunda('ss', async () => {
            const seq = ++this.urutan.ss;
            const { ok, data } = await this.minta(url.satusehat, lewatNik ? { ...kriteria, nik } : kriteria);
            const sama = lewatNik ? this.nik.trim() === nik : this.nama.trim() === kriteria.nama && this.tgl_lahir === kriteria.tgl_lahir;
            if (seq !== this.urutan.ss || !sama) return;
            if (!ok || !data.ditemukan) return;
            if (data.ihs) this.isi('ihs', data.ihs);
            Object.entries(data.isi).forEach(([k, v]) => {
                if (String(this.ambil(k)).trim()) return;
                this.isi(k, v);
            });
            if (data.wilayah.length && !this.wilayahLengkap) {
                window.dispatchEvent(new CustomEvent('wilayah-isi', { detail: data.wilayah }));
            }
        }, 700);
    },
});
