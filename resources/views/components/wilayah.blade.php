@props(['rantai' => []])
<div class="fw grid w-full gap-4 sm:grid-cols-2 lg:grid-cols-4" x-data="wilayah(@js(route('wilayah')), @js($rantai))">
    @foreach (['Provinsi', 'Kabupaten/Kota', 'Kecamatan', 'Desa/Kelurahan'] as $label)
        <label class="min-w-0">
            <div class="lbl">{{ $label }}</div>
            <select aria-label="{{ $label }}"></select>
        </label>
    @endforeach
    <input type="hidden" name="wilayah_kode" value="{{ end($rantai) ?: '' }}">
</div>
