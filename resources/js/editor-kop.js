/** Editor kop surat (CKEditor 5, lisensi GPL). Dimuat hanya di halaman yang memakainya. */
export default (urlUnggah) => ({
    async init() {
        const ck = await import('./ckeditor-paket');

        // Instans editor sengaja tidak disimpan di data Alpine: proxy reaktifnya merusak CKEditor.
        await ck.ClassicEditor.create({
            attachTo: this.$refs.isi,
            licenseKey: 'GPL',
            translations: [ck.bahasa],
            language: 'id',
            plugins: [
                ck.Essentials, ck.SourceEditing, ck.GeneralHtmlSupport, ck.Paragraph, ck.Heading, ck.Bold, ck.Italic, ck.Underline, ck.Alignment, ck.FontSize, ck.FontColor,
                ck.HorizontalLine, ck.Table, ck.TableToolbar, ck.TableProperties, ck.TableCellProperties,
                ck.Image, ck.ImageUpload, ck.ImageResize, ck.ImageStyle, ck.ImageToolbar, ck.SimpleUploadAdapter,
            ],
            toolbar: ['sourceEditing', '|', 'uploadImage', 'insertTable', 'horizontalLine', '|', 'heading', 'fontSize', 'fontColor', '|', 'bold', 'italic', 'underline', 'alignment', '|', 'undo', 'redo'],
            // Tanpa ini editor membuang elemen dan gaya yang ditulis lewat tombol sumber HTML. Server tetap menyaringnya.
            htmlSupport: { allow: [{ name: /^(div|p|span|h[1-4]|table|thead|tbody|tr|td|th|colgroup|col|figure|figcaption|img|hr|ul|ol|li|strong|b|em|i|u|s)$/, attributes: true, classes: true, styles: true }] },
            image: {
                upload: { types: ['png', 'jpeg'] },
                toolbar: ['imageStyle:inline', 'imageStyle:alignLeft', 'imageStyle:alignCenter', 'imageStyle:alignRight', '|', 'resizeImage'],
                styles: { options: ['inline', 'alignLeft', 'alignCenter', 'alignRight'] },
            },
            table: { contentToolbar: ['tableColumn', 'tableRow', 'mergeTableCells', 'tableProperties', 'tableCellProperties'] },
            simpleUpload: { uploadUrl: urlUnggah, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } },
        });
    },
});
