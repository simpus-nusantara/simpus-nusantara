import TomSelect from 'tom-select';
import 'tom-select/dist/css/tom-select.default.css';

/** <select> dengan kotak cari. Dengan data-kirim, formulirnya dikirim otomatis saat pilihan berubah. */
export default () => ({
    init() {
        const el = this.$el;
        // Instance disimpan di luar state Alpine agar tidak dibungkus proxy.
        new TomSelect(el, {
            maxOptions: null,
            allowEmptyOption: true,
            onChange: () => el.dataset.kirim !== undefined && el.form?.requestSubmit(),
        });
    },
});
