/** Hanya bagian CKEditor yang dipakai, agar berkas yang diunduh peramban lebih kecil. */
import 'ckeditor5/ckeditor5.css';

export {
    Alignment, Bold, ClassicEditor, Essentials, FontColor, FontSize, GeneralHtmlSupport, Heading, HorizontalLine, Image, ImageResize, ImageStyle,
    ImageToolbar, ImageUpload, Italic, Paragraph, SimpleUploadAdapter, SourceEditing, Table, TableCellProperties, TableProperties, TableToolbar, Underline,
} from 'ckeditor5';
export { default as bahasa } from 'ckeditor5/translations/id.js';
