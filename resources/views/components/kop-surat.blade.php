@props(['puskesmas'])
{{-- Kop surat untuk dokumen cetak. Isinya sudah disaring saat disimpan (App\Support\KopSurat). --}}
@if ($puskesmas->kop_surat)
    <style>
        .kop-surat { overflow: hidden; }
        .kop-surat p, .kop-surat h1, .kop-surat h2, .kop-surat h3, .kop-surat h4 { margin: 0 0 4px; }
        .kop-surat figure { margin: 0 auto; display: table; }
        .kop-surat img { max-width: 100%; height: auto; }
        .kop-surat figure.image_resized img { width: 100%; }
        .kop-surat .image-style-block-align-left { margin-left: 0; }
        .kop-surat .image-style-block-align-right { margin-right: 0; }
        .kop-surat .image-style-side, .kop-surat .image-style-align-right { float: right; margin-left: 12px; }
        .kop-surat .image-style-align-left { float: left; margin-right: 12px; }
        .kop-surat figure.table { display: table; width: 100%; }
        .kop-surat table { border-collapse: collapse; width: 100%; }
        .kop-surat td, .kop-surat th { padding: 2px 6px; vertical-align: middle; }
    </style>
    <div {{ $attributes->class('kop-surat') }}>{!! $puskesmas->kop_surat !!}</div>
@endif
