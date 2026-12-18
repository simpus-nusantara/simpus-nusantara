import TomSelect from 'tom-select';
import { ambil } from './bpjs';

const HARI = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
// Warna aksen per kelompok poli (kelas ditulis utuh agar ikut dibangun Tailwind).
const AKSEN = [
    ['border-l-[#15803D]', 'bg-[#15803D]/10 text-[#15803D]'],
    ['border-l-[#0E7C86]', 'bg-[#0E7C86]/10 text-[#0E7C86]'],
    ['border-l-[#B5651D]', 'bg-[#B5651D]/10 text-[#B5651D]'],
    ['border-l-[#3B6FB6]', 'bg-[#3B6FB6]/10 text-[#3B6FB6]'],
    ['border-l-[#6B8E23]', 'bg-[#6B8E23]/10 text-[#6B8E23]'],
];

/** Jadwal praktik per poli. Setiap perubahan disimpan otomatis setelah jeda singkat. */
export default ({ jadwal, namaPoli, poliBaru, url, hfis = null }) => ({
    HARI,
    nomor: jadwal.length,
    rows: jadwal.map((s, kunci) => ({ ...s, hari: Number(s.hari), kuota: Number(s.kuota), kunci })),
    hfis: null,
    galatHfis: '',
    toast: null,
    modal: false,
    pilih: '',
    galatModal: '',
    sibuk: false,
    versi: 0,
    antre: Promise.resolve(),
    timer: null,
    ts: null,

    async init() {
        if (!hfis) return;
        try {
            this.hfis = (await ambil(hfis.url)).sesi.filter((s) => s.kode_dokter.toLowerCase() === hfis.kode.toLowerCase());
        } catch (e) {
            this.galatHfis = e.message;
        }
    },

    get kelompok() {
        const peta = new Map();
        this.rows.forEach((r) => peta.set(r.poli_id, [...(peta.get(r.poli_id) ?? []), r]));
        return [...peta.entries()]
            .map(([id, sesi]) => ({ id, nama: namaPoli[id] ?? '', sesi: sesi.sort((a, b) => a.hari - b.hari || a.mulai.localeCompare(b.mulai)) }))
            .sort((a, b) => a.nama.localeCompare(b.nama))
            .map((g, i) => ({ ...g, garis: AKSEN[i % AKSEN.length][0], lencana: AKSEN[i % AKSEN.length][1] }));
    },

    /** Bandingkan satu sesi lokal dengan HFIS: [kelas badge, teks]. */
    tanda(s) {
        if (!this.hfis) return null;
        const sehari = this.hfis.filter((h) => h.poli_id === s.poli_id && h.hari === Number(s.hari));
        const sama = sehari.find((h) => h.mulai === s.mulai && h.selesai === s.selesai);
        if (sama) return sama.kuota === Number(s.kuota) ? ['b-g', '✓ Sesuai HFIS'] : ['b-o', 'Kuota beda HFIS'];
        return sehari.length ? ['b-o', 'Belum sesuai HFIS'] : ['b-n', 'Belum ada di HFIS'];
    },

    ubah(fn) {
        this.versi++;
        fn();
        this.toast = { jenis: 'tunggu', teks: 'Menyimpan perubahan…' };
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.simpan(), 800);
    },
    kuota(s, nilai) {
        s.kuota = Math.max(0, Math.min(999, parseInt(nilai || '0', 10) || 0));
        this.ubah(() => {});
    },
    hapus(s) {
        this.ubah(() => (this.rows = this.rows.filter((r) => r !== s)));
    },
    hapusPoli(id) {
        this.ubah(() => (this.rows = this.rows.filter((r) => r.poli_id !== id)));
    },
    tambahSesi(g) {
        const dipakai = new Set(g.sesi.map((s) => s.hari));
        const hari = [1, 2, 3, 4, 5, 6, 7].find((h) => !dipakai.has(h)) ?? 1;
        this.ubah(() => this.rows.push({ kunci: this.nomor++, poli_id: g.id, hari, mulai: '08:00', selesai: '17:00', kuota: 0 }));
    },

    /** Kirim jadwal ke server; hasil server dipakai hanya bila belum ada perubahan baru. */
    kirim(daftar, versi) {
        this.antre = this.antre.then(async () => {
            const r = await fetch(url, {
                method: 'PUT',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: JSON.stringify({ jadwal: daftar.map(({ poli_id, hari, mulai, selesai, kuota }) => ({ poli_id, hari, mulai, selesai, kuota })) }),
            }).catch(() => null);
            const j = r ? await r.json().catch(() => ({})) : {};
            if (r?.ok) return versi === this.versi ? '' : null;
            return j.errors?.jadwal?.[0] ?? Object.values(j.errors ?? {})[0]?.[0] ?? (r ? j.message || 'Gagal menyimpan jadwal.' : 'Tidak dapat terhubung ke server. Coba lagi.');
        });
        return this.antre;
    },
    async simpan() {
        const versi = this.versi;
        const galat = await this.kirim(this.rows, versi);
        if (galat === null) return; // ada perubahan lebih baru; simpan berikutnya yang menentukan
        this.toast = galat ? { jenis: 'galat', teks: `Belum tersimpan: ${galat}` } : { jenis: 'ok', teks: 'Perubahan tersimpan otomatis' };
        if (!galat) setTimeout(() => this.toast?.jenis === 'ok' && (this.toast = null), 2600);
    },

    bukaModal() {
        this.pilih = this.galatModal = '';
        this.modal = true;
        this.$nextTick(() => {
            this.ts ??= new TomSelect(this.$refs.poliBaru, { valueField: 'id', labelField: 'nama', searchField: ['nama'], maxOptions: null, placeholder: 'Cari & pilih poli…', onChange: (v) => (this.pilih = v) });
            const ada = new Set(this.rows.map((r) => r.poli_id));
            this.ts.clear(true);
            this.ts.clearOptions();
            this.ts.addOptions(poliBaru.filter((p) => !ada.has(p.id)));
        });
    },
    /** Poli baru: jadwal bawaan Senin–Minggu 08:00–17:00, langsung disimpan. */
    async tambahPoli() {
        if (!this.pilih) return (this.galatModal = 'Pilih poli terlebih dahulu.');
        this.sibuk = true;
        this.versi++;
        const baru = [1, 2, 3, 4, 5, 6, 7].map((hari) => ({ kunci: this.nomor++, poli_id: this.pilih, hari, mulai: '08:00', selesai: '17:00', kuota: 0 }));
        const galat = await this.kirim([...this.rows, ...baru], this.versi);
        this.sibuk = false;
        if (galat) return (this.galatModal = galat);
        this.rows.push(...baru);
        this.modal = false;
        this.toast = { jenis: 'ok', teks: 'Jadwal ditambahkan (Senin–Minggu, 08:00–17:00)' };
        setTimeout(() => this.toast?.jenis === 'ok' && (this.toast = null), 2600);
    },
});
