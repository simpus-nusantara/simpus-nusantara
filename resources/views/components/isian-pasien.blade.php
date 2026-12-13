@props(['nama', 'label', 'type' => 'text', 'value' => null, 'wajib' => false])
<label {{ $attributes->only('class') }}>
    <div class="lbl">{{ $label }}@if ($wajib) <span class="text-[#B42318]">*</span>@endif</div>
    <input @class(['inp', 'bad' => $errors->has($nama)]) type="{{ $type }}" name="{{ $nama }}" value="{{ $value }}" {{ $attributes->except('class') }}>
    @error($nama)
        <div class="mt-1 text-[12px] text-red-700">{{ $message }}</div>
    @enderror
</label>
