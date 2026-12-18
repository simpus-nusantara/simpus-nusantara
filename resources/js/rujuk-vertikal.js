import TomSelect from 'tom-select';

/**
 * Rujuk vertikal (spesialis) pada form pemeriksaan: pilih spesialis, subspesialis, sarana, dan tanggal rujuk,
 * lalu pilih rumah sakit tujuan dari daftar faskes PCare. Hasilnya dikirim bersama form lewat input tersembunyi.
 */
export default ({ status, awal, urls, hariIni }) => {
    // Instance Tom Select disimpan di luar state Alpine agar tidak dibungkus proxy.
    const tom = {};

    return {
    status,
    pilih: awal && awal.kdppk ? { ...awal } : null,
    buka: false,
    spesialis: [],
    subspesialis: [],
    sarana: [],
    kdSpesialis: awal?.kdSpesialis ?? '',
    kdSubSpesialis: awal?.kdSubSpesialis ?? '',
    kdSarana: awal?.kdSarana ?? '',
    tgl: awal?.tglEstRujuk ?? hariIni,
    hariIni,
    faskes: null,
    muat: '',
    galat: '',

    ganti() {
        if (this.status === 'Rujuk Vertikal' && !this.pilih) {
            this.bukaModal();
        }
    },

    async bukaModal() {
        this.buka = true;
        this.galat = '';
        this.faskes = null;
        if (!this.spesialis.length) {
            await this.ambil('spesialis', urls.spesialis, (d) => (this.spesialis = d));
        }
        if (!this.sarana.length) {
            await this.ambil('sarana', urls.sarana, (d) => (this.sarana = d));
        }
        this.$nextTick(() => this.siapkan());
        if (this.kdSpesialis && !this.subspesialis.length) {
            await this.muatSub();
        }
    },

    async ambil(nama, url, simpan) {
        this.muat = nama;
        this.galat = '';
        try {
            const r = await fetch(url, { headers: { Accept: 'application/json' } });
            const d = await r.json().catch(() => ({}));
            if (!r.ok) {
                this.galat = d.message ?? Object.values(d.errors ?? {})[0]?.[0] ?? 'Data BPJS gagal dimuat.';
                return;
            }
            simpan(d);
        } catch {
            this.galat = 'Data BPJS gagal dimuat: koneksi bermasalah.';
        } finally {
            this.muat = '';
        }
    },

    async muatSub() {
        this.subspesialis = [];
        this.faskes = null;
        this.isi('subspesialis', [], '');
        if (!this.kdSpesialis) {
            return;
        }
        await this.ambil('sub', urls.subspesialis.replace('__KODE__', encodeURIComponent(this.kdSpesialis)), (d) => (this.subspesialis = d));
        this.isi('subspesialis', this.subspesialis, this.kdSubSpesialis);
    },

    /** Spesialis, subspesialis, dan sarana berupa kotak pilih yang bisa dicari (Tom Select). */
    siapkan() {
        const buat = (ref, pilihan) => {
            const el = this.$refs[ref];
            if (!el || el.tomselect) {
                return;
            }
            tom[ref] = new TomSelect(el, { maxOptions: null, allowEmptyOption: true, dropdownParent: 'body', onChange: pilihan });
        };
        buat('spesialis', (v) => {
            this.kdSpesialis = v;
            this.kdSubSpesialis = '';
            this.muatSub();
        });
        buat('subspesialis', (v) => {
            this.kdSubSpesialis = v;
            this.faskes = null;
        });
        buat('sarana', (v) => {
            this.kdSarana = v;
            this.faskes = null;
        });
        this.isi('spesialis', this.spesialis, this.kdSpesialis);
        this.isi('sarana', this.sarana, this.kdSarana);
        this.isi('subspesialis', this.subspesialis, this.kdSubSpesialis);
    },

    isi(ref, daftar, nilai) {
        const ts = tom[ref];
        if (!ts) {
            return;
        }
        ts.clear(true);
        ts.clearOptions();
        ts.addOption({ value: '', text: ref === 'sarana' ? '— Tanpa sarana —' : `— Pilih ${ref} —` });
        ts.addOptions(daftar.map((x) => ({ value: x.kode, text: x.nama })));
        ts.setValue(nilai || '', true);
        // Subspesialis hanya aktif bila ada pilihan.
        if (ref === 'subspesialis') {
            daftar.length ? ts.enable() : ts.disable();
        }
    },

    namaDari(daftar, kode) {
        return daftar.find((x) => x.kode === kode)?.nama ?? '';
    },

    bisaCari() {
        return !!this.kdSubSpesialis && !!this.tgl && this.tgl >= this.hariIni && !this.muat;
    },

    async cari() {
        this.faskes = null;
        const q = new URLSearchParams({ subspesialis: this.kdSubSpesialis, sarana: this.kdSarana || '0', tgl: this.tgl });
        await this.ambil('faskes', `${urls.faskes}?${q}`, (d) => (this.faskes = d));
    },

    pilihFaskes(f) {
        this.pilih = {
            jenis: 'spesialis',
            kdppk: f.kdppk,
            nmppk: f.nama,
            tglEstRujuk: this.tgl,
            kdSpesialis: this.kdSpesialis,
            nmSpesialis: this.namaDari(this.spesialis, this.kdSpesialis),
            kdSubSpesialis: this.kdSubSpesialis,
            nmSubSpesialis: this.namaDari(this.subspesialis, this.kdSubSpesialis),
            kdSarana: this.kdSarana && this.kdSarana !== '0' ? this.kdSarana : '',
            nmSarana: this.kdSarana && this.kdSarana !== '0' ? this.namaDari(this.sarana, this.kdSarana) : '',
        };
        this.buka = false;
    },

    tanggal(t) {
        const [y, m, d] = (t ?? '').split('-');
        return y ? `${d}-${m}-${y}` : '';
    },
};
};
