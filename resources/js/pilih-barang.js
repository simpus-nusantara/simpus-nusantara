import TomSelect from 'tom-select';
import 'tom-select/dist/css/tom-select.default.css';

/**
 * <select x-barang="{ opsi: [...], baris: b }"> dengan kotak cari.
 * Pilihan dikirim sebagai data biasa; nilai terpilih ditulis ke baris.obat_id dan event `change` dipancarkan.
 */
export default (Alpine) => {
    Alpine.directive('barang', (el, { expression }, { evaluate }) => {
        const { opsi, baris } = evaluate(expression);
        // Instance disimpan di luar state Alpine agar tidak dibungkus proxy.
        new TomSelect(el, {
            valueField: 'id',
            labelField: 'nama',
            searchField: ['nama'],
            maxOptions: null,
            // Tabel punya overflow sendiri; dropdown dipasang di body agar tidak terpotong.
            dropdownParent: 'body',
            options: JSON.parse(JSON.stringify(opsi)),
            items: baris.obat_id ? [baris.obat_id] : [],
            placeholder: 'Cari & pilih barang…',
            onChange: (nilai) => {
                baris.obat_id = nilai;
                el.dispatchEvent(new Event('change'));
            },
        });
    });
};
