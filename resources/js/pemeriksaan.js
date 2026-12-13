import TomSelect from 'tom-select';

const petaLab = (l) => ({ kode: l.kode ?? '', nama: l.nama, hasil: l.hasil ?? '', satuan: l.satuan ?? '', status: l.status ?? 'Menunggu', parameter: l.parameter ?? [], permintaan: String(l.permintaan ?? 1), dokter: l.dokter ?? '', waktu: l.waktu_order ?? '', petugas: l.petugas ?? '' });

/** Form pemeriksaan dokter: diagnosa (cari ICD-10 di server), tindakan, dan resep. */
export default ({ awal, tindakan, obat, labMaster, dokterOrder, aturan: aturanAwal, urlIcd, urlDaftar, terkunci }) => ({
    simpan: { teks: '', galat: false },
    penunda: null,
    terakhir: '',
    keluhan: awal.keluhan ?? '',
    diagnosa: Object.values(awal.diagnosa ?? {}).map((d) => ({ kode: d.kode, nama: d.nama ?? '' })),
    tindakan: Object.values(awal.tindakan ?? {}).map((t) => ({ kode: t.kode, nama: t.nama ?? '', tarif: Number(t.tarif ?? 0), qty: Number(t.qty ?? 1) })),
    resep: Object.values(awal.resep ?? {}).map((r) => ({ obat_id: r.obat_id, nama: r.nama ?? '', kode: r.kode ?? '', qty: Number(r.qty ?? 1), aturan: r.aturan ?? '' })),
    lab: Object.values(awal.lab ?? {}).map((l) => petaLab(l)),
    lihat: null,
    // Modal input: jenis yang terbuka, indeks baris yang diubah (null = tambah baru), dan isian sementara.
    modal: '',
    idx: null,
    galatModal: '',
    f: { kode: '', nama: '', tindakanKode: '', qtyTindakan: 1, obatId: '', qty: 10, aturan: '3x1 sesudah makan', labPilih: [], labCari: '' },
    aturanList: [...aturanAwal],

    // Diagnosa pertama selalu Primer; memilih yang lain sebagai primer memindahkannya ke urutan teratas.
    jadikanPrimer(i) {
        this.diagnosa.unshift(...this.diagnosa.splice(i, 1));
    },

    init() {
        // Aturan pada resep tersimpan harus selalu ada di pilihan.
        this.resep.forEach((r) => this.tambahAturan(r.aturan));
        if (terkunci) return;
        // Setiap tambah, hapus, atau ubah jumlah langsung disimpan ke database.
        ['diagnosa', 'tindakan', 'resep', 'lab'].forEach((k) => this.$watch(k, () => this.jadwalkan(), { deep: true }));
        // Instance TomSelect disimpan di luar state Alpine agar tidak dibungkus proxy.
        new TomSelect(this.$refs.icd, {
            valueField: 'kode',
            labelField: 'nama',
            searchField: [],
            placeholder: 'Cari kode atau nama diagnosa ICD-10…',
            render: { option: (d, esc) => `<div><b>${esc(d.kode)}</b> — ${esc(d.nama)}</div>`, item: (d, esc) => `<div>${esc(d.kode)}</div>` },
            load: (q, kembali) => fetch(`${urlIcd}?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } })
                .then((r) => r.json()).then(kembali).catch(() => kembali()),
            shouldLoad: () => true,
            onChange: (kode) => {
                const d = kode ? this.$refs.icd.tomselect.options[kode] : null;
                this.f.kode = d?.kode ?? '';
                this.f.nama = d?.nama ?? '';
            },
        });
        new TomSelect(this.$refs.tindakan, {
            maxOptions: null,
            placeholder: 'Cari tindakan…',
            onChange: (kode) => (this.f.tindakanKode = kode),
        });
        // Aturan pakai: pilih dari daftar, atau ketik yang baru lalu Enter agar menjadi referensi.
        new TomSelect(this.$refs.aturan, {
            maxOptions: null,
            create: true,
            createOnBlur: true,
            persist: true,
            placeholder: 'Pilih atau ketik aturan pakai…',
            render: { option_create: (d, esc) => `<div class="create">Tambah aturan baru: <b>${esc(d.input)}</b></div>` },
            onChange: (v) => (this.f.aturan = v),
        });
        new TomSelect(this.$refs.obat, { maxOptions: null, placeholder: 'Cari obat…', onChange: (id) => (this.f.obatId = id) });
    },
    muatan() {
        return { diagnosa: this.diagnosa, tindakan: this.tindakan, resep: this.resep, lab_order: this.lab.map((l) => ({ nama: l.nama, kode: l.kode, permintaan: l.permintaan })) };
    },
    jadwalkan() {
        // Isi yang baru diterima dari server tidak dikirim balik.
        if (JSON.stringify(this.muatan()) === this.terakhir) return;
        clearTimeout(this.penunda);
        this.simpan = { teks: 'Menyimpan…', galat: false };
        this.penunda = setTimeout(() => this.kirim(), 400);
    },
    async kirim() {
        const token = document.querySelector('meta[name="csrf-token"]')?.content;
        const badan = this.muatan();
        try {
            const r = await fetch(urlDaftar, { method: 'PUT', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(badan) });
            if (r.ok) {
                // Server memberi nomor permintaan, dokter, dan waktu order; pakai itu agar simpan berikutnya tidak membuat permintaan ganda.
                const d = await r.json().catch(() => ({}));
                d.lab && (this.lab = d.lab.map((l) => this.petaLab(l)));
                this.terakhir = JSON.stringify(this.muatan());

                return (this.simpan = { teks: 'Tersimpan', galat: false });
            }
            const d = await r.json().catch(() => ({}));
            this.simpan = { teks: `Belum tersimpan: ${Object.values(d.errors ?? {})[0]?.[0] ?? d.message ?? 'periksa isian'}`, galat: true };
        } catch {
            this.simpan = { teks: 'Belum tersimpan: koneksi bermasalah', galat: true };
        }
    },
    petaLab(l) {
        return petaLab(l);
    },
    tambahAturan(nama) {
        const n = (nama ?? '').trim();
        n && !this.aturanList.some((a) => a.toLowerCase() === n.toLowerCase()) && this.aturanList.push(n);
    },
    // Buka modal tambah (i = null) atau ubah baris ke-i untuk diagnosa, tindakan, resep, atau lab.
    bukaModal(jenis, i = null) {
        this.modal = jenis;
        this.idx = i;
        this.galatModal = '';
        const b = i === null ? null : this[jenis][i];
        if (jenis === 'diagnosa') {
            const ts = this.$refs.icd.tomselect;
            ts.clear(true);
            this.f.kode = b?.kode ?? '';
            this.f.nama = b?.nama ?? '';
            if (b) {
                ts.addOption({ kode: b.kode, nama: b.nama });
                ts.setValue(b.kode, true);
            }
        } else if (jenis === 'tindakan') {
            const ts = this.$refs.tindakan.tomselect;
            this.f.tindakanKode = b?.kode ?? '';
            this.f.qtyTindakan = b?.qty ?? 1;
            b ? ts.setValue(b.kode, true) : ts.clear(true);
        } else if (jenis === 'resep') {
            this.f.obatId = b?.obat_id ?? '';
            this.f.qty = b?.qty ?? 10;
            this.f.aturan = b?.aturan ?? '3x1 sesudah makan';
            const o = this.$refs.obat.tomselect;
            this.f.obatId ? o.setValue(this.f.obatId, true) : o.clear(true);
            const a = this.$refs.aturan.tomselect;
            a.addOption({ value: this.f.aturan, text: this.f.aturan });
            a.setValue(this.f.aturan, true);
        } else {
            this.f.labPilih = [];
            this.f.labCari = '';
        }
    },
    simpanModal() {
        const i = this.idx;
        const taruh = (daftar, item) => (i === null ? daftar.push(item) : daftar.splice(i, 1, item));
        const galat = (teks) => (this.galatModal = teks);
        this.galatModal = '';
        if (this.modal === 'diagnosa') {
            if (!this.f.kode) return galat('Pilih diagnosa ICD-10.');
            if (this.diagnosa.some((d, n) => d.kode === this.f.kode && n !== i)) return galat('Diagnosa sudah ada dalam daftar.');
            taruh(this.diagnosa, { kode: this.f.kode, nama: this.f.nama });
        } else if (this.modal === 'tindakan') {
            const t = tindakan.find((x) => x.kode === this.f.tindakanKode);
            if (!t) return galat('Pilih tindakan.');
            taruh(this.tindakan, { ...t, qty: Math.min(99, Math.max(1, Number(this.f.qtyTindakan) || 1)) });
        } else if (this.modal === 'resep') {
            const o = obat.find((x) => x.id === this.f.obatId);
            const aturan = (this.f.aturan ?? '').trim();
            if (!o) return galat('Pilih obat.');
            if (!aturan) return galat('Aturan pakai wajib diisi.');
            this.tambahAturan(aturan);
            taruh(this.resep, { obat_id: o.id, kode: o.kode, nama: o.nama, qty: Math.max(1, Number(this.f.qty) || 1), aturan });
        } else {
            // Beberapa pemeriksaan ditambahkan sekaligus; yang sudah diorder dilewati.
            const baru = labMaster.filter((m) => this.f.labPilih.includes(m.kode) && !this.sudahDiorder(m.kode));
            if (!baru.length) return galat('Pilih minimal satu pemeriksaan.');
            // Satu kali "Tambah" = satu permintaan lab dengan banyak pemeriksaan; nomor resminya diberikan server saat disimpan.
            const permintaan = `baru-${Date.now()}`;
            baru.forEach((m) => this.lab.push({ kode: m.kode, nama: m.nama, hasil: '', satuan: '', status: 'Menunggu', parameter: [], permintaan, dokter: dokterOrder, waktu: '', petugas: '' }));
        }
        this.modal = '';
    },
    // Daftar centang order lab: dikelompokkan per kelompok, bisa dicari, dan yang sudah diorder tidak bisa dipilih lagi.
    // Order lab dikelompokkan per permintaan (urut kemunculan); i = indeks asli untuk nama input form.
    labPermintaan() {
        const grup = [];
        this.lab.forEach((l, i) => {
            let g = grup.find((x) => x.id === l.permintaan);
            if (!g) grup.push((g = { id: l.permintaan, dokter: l.dokter, waktu: l.waktu, baru: l.permintaan.startsWith('baru'), item: [] }));
            g.item.push({ l, i });
        });
        return grup.map((g, n) => ({ ...g, no: n + 1, petugas: [...new Set(g.item.map((x) => x.l.petugas).filter(Boolean))].join(', ') }));
    },
    sudahDiorder(kode) {
        return this.lab.some((l) => l.kode === kode);
    },
    labGrup() {
        const kata = this.f.labCari.trim().toLowerCase();
        const grup = new Map();
        labMaster
            .filter((m) => !kata || `${m.nama} ${m.kode} ${m.kelompok}`.toLowerCase().includes(kata))
            .forEach((m) => grup.set(m.kelompok, [...(grup.get(m.kelompok) ?? []), m]));
        return [...grup].map(([kelompok, item]) => ({ kelompok, item }));
    },
    grupLengkap(grup) {
        const bisa = grup.item.filter((m) => !this.sudahDiorder(m.kode));
        return bisa.length > 0 && bisa.every((m) => this.f.labPilih.includes(m.kode));
    },
    pilihGrup(grup, cek) {
        const kode = grup.item.filter((m) => !this.sudahDiorder(m.kode)).map((m) => m.kode);
        this.f.labPilih = cek ? [...new Set([...this.f.labPilih, ...kode])] : this.f.labPilih.filter((k) => !kode.includes(k));
    },
    get total() {
        return this.tindakan.reduce((j, t) => j + t.tarif * (Number(t.qty) || 1), 0);
    },
    rupiah: (n) => 'Rp ' + Number(n).toLocaleString('id-ID'),
});
