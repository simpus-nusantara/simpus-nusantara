const KOLOM = ['suhu', 'saturasi_oksigen', 'kesadaran', 'tinggi_badan', 'berat_badan', 'lingkar_perut', 'sistole', 'diastole', 'respiratory_rate', 'heart_rate'];

/** Form tanda-tanda vital: IMT dihitung otomatis; isian bisa dibawa dari kunjungan sebelumnya. */
export default ({ awal, sebelumnya, catatan }) => ({
    nilai: Object.fromEntries(KOLOM.map((k) => [k, awal[k] ?? ''])),
    catatan: awal.catatan ?? catatan ?? '',
    otomatis: !Object.keys(awal).length && Object.keys(sebelumnya).length > 0,

    init() {
        if (this.otomatis) this.isiDariSebelumnya();
    },
    isiDariSebelumnya() {
        KOLOM.forEach((k) => (this.nilai[k] = sebelumnya[k] ?? ''));
    },
    kosongkan() {
        KOLOM.forEach((k) => (this.nilai[k] = ''));
    },
    ganti() {
        this.otomatis ? this.isiDariSebelumnya() : this.kosongkan();
    },
    get imt() {
        const t = Number(this.nilai.tinggi_badan) / 100;
        const b = Number(this.nilai.berat_badan);
        return t > 0 && b > 0 ? b / (t * t) : null;
    },
    get imtTeks() {
        return this.imt === null ? '' : this.imt.toFixed(2).replace('.', ',');
    },
    get kategori() {
        const i = this.imt;
        if (i === null) return '';
        return i < 18.5 ? 'Kurus' : i < 25 ? 'Normal' : i < 30 ? 'Gemuk' : 'Obesitas';
    },
});
