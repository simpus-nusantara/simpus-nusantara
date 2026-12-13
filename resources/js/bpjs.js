const ambil = async (url) => {
    const r = await fetch(url, { headers: { Accept: 'application/json' } });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(j.message || 'Tidak dapat terhubung ke server.');
    return j;
};

export const rahasia = (url, mask) => ({
    tampak: false,
    asli: false,
    /** Nilai tersimpan tidak pernah ada di halaman; yang tampil hanya penandanya. */
    kosongkan() {
        if (this.$refs.isian.value === mask) this.$refs.isian.value = '';
    },
    pulihkan() {
        const isian = this.$refs.isian;
        if (isian.value === '' && isian.dataset.tersimpan === '1') isian.value = mask;
    },
    /** Nilai asli diambil hanya saat diminta (tercatat di log) dan dibuang lagi saat disembunyikan. */
    async lihat() {
        const isian = this.$refs.isian;
        if (this.tampak) {
            if (this.asli) isian.value = mask;
            this.tampak = this.asli = false;
            return;
        }
        if (isian.value === mask) {
            const r = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
            if (r.ok) {
                isian.value = (await r.json()).nilai;
                this.asli = true;
            }
        }
        this.tampak = true;
    },
});

export const referensi = (url) => ({
    buka: false,
    muat: false,
    galat: '',
    baris: null,
    q: '',
    tkp: '10',
    tampil(langsung) {
        this.buka = true;
        if (langsung) this.cari();
    },
    async cari() {
        [this.muat, this.galat, this.baris] = [true, '', null];
        try {
            this.baris = (await ambil(`${url}?${new URLSearchParams({ q: this.q, tkp: this.tkp })}`)).baris;
        } catch (e) {
            this.galat = e.message;
        }
        this.muat = false;
    },
});

export const hfis = (url, tanggal) => ({
    buka: false,
    muat: false,
    galat: '',
    poli: [],
    sesi: null,
    tab: 0,
    hari: Array.from({ length: 7 }, (_, i) => {
        const d = new Date(`${tanggal}T00:00:00`);
        d.setDate(d.getDate() + i);
        const iso = [d.getFullYear(), String(d.getMonth() + 1).padStart(2, '0'), String(d.getDate()).padStart(2, '0')].join('-');
        const nama = d.toLocaleDateString('id-ID', { weekday: 'long' });
        return { iso, label: `${nama.charAt(0).toUpperCase()}${nama.slice(1)}, ${d.toLocaleDateString('id-ID', { day: '2-digit', month: '2-digit', year: 'numeric' }).replaceAll('-', '/')}` };
    }),
    async cari() {
        [this.buka, this.muat, this.galat, this.sesi, this.tab] = [true, true, '', null, 0];
        try {
            const j = await ambil(`${url}?${new URLSearchParams({ tanggal })}`);
            [this.poli, this.sesi] = [j.poli, j.sesi];
        } catch (e) {
            this.galat = e.message;
        }
        this.muat = false;
    },
    /** Dokter di satu poli pada tanggal tab yang dipilih. */
    dokter(poliId) {
        return (this.sesi ?? []).filter((s) => s.poli_id === poliId && s.tanggal === this.hari[this.tab].iso).sort((a, b) => a.nama_dokter.localeCompare(b.nama_dokter) || a.mulai.localeCompare(b.mulai));
    },
});

export { ambil };
