import TomSelect from 'tom-select';
import 'tom-select/dist/css/tom-select.default.css';

/** Pilihan berjenjang provinsi → desa, dengan kotak cari di tiap dropdown. */
export default (url, rantai) => ({
    async init() {
        const hidden = this.$el.querySelector('[name=wilayah_kode]');
        const pilihan = this.$el.querySelectorAll('select');
        // Instance disimpan di luar state Alpine agar tidak dibungkus proxy.
        const ts = [...pilihan].map((el) => new TomSelect(el, { valueField: 'kode', labelField: 'nama', searchField: ['nama'], maxOptions: null, placeholder: '— Pilih —', allowEmptyOption: true }));
        const muat = async (i, nilai) => {
            const induk = i === 0 ? '' : ts[i - 1].getValue();
            const r = await fetch(`${url}?induk=${encodeURIComponent(induk)}`, { headers: { Accept: 'application/json' } });
            ts[i].clearOptions();
            ts[i].addOptions(r.ok ? await r.json() : []);
            ts[i].setValue(nilai ?? '', true);
            ts[i].enable();
        };
        // Pilihan yang belum sampai desa dikirim apa adanya agar ditolak, bukan hilang diam-diam.
        const simpan = () => (hidden.value = [...ts].reverse().find((t) => t.getValue())?.getValue() ?? '');

        ts.forEach((t, i) => {
            if (i > 0) t.disable();
            t.on('change', async () => {
                for (let j = i + 1; j < 4; j++) {
                    ts[j].clear(true);
                    ts[j].clearOptions();
                    ts[j].disable();
                }
                if (i < 3 && t.getValue()) await muat(i + 1);
                simpan();
                hidden.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });

        // Pengisian dari luar (mis. data SatuSehat): pilih berjenjang provinsi → desa.
        window.addEventListener('wilayah-isi', async ({ detail }) => {
            for (let i = 0; i < 4; i++) {
                if (i > 0) await muat(i, detail[i]);
                else ts[0].setValue(detail[0], true);
            }
            simpan();
            hidden.dispatchEvent(new Event('change', { bubbles: true }));
        });

        for (let i = 0; i < 4; i++) {
            if (i === 0 || ts[i - 1].getValue()) await muat(i, rantai[i]);
        }
    },
});
