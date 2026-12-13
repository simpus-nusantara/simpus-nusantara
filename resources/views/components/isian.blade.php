@props(['nama', 'label', 'type' => 'text', 'options' => [], 'value' => null, 'wajib' => false])
<label class="fh">
    <div class="lbl">{{ $label }}{{ $wajib ? ' *' : '' }}</div>
    @if ($type === 'select')
        <select @class(['inp', 'bad' => $errors->has($nama)]) name="{{ $nama }}" {{ $attributes }} @required($wajib)>
            <option value="">— Pilih —</option>
            @foreach ($options as $kunci => $teks)
                <option value="{{ $kunci }}" @selected((string) old($nama, $value) === (string) $kunci)>{{ $teks }}</option>
            @endforeach
        </select>
    @else
        <input @class(['inp', 'bad' => $errors->has($nama)]) type="{{ $type }}" name="{{ $nama }}" value="{{ old($nama, $value) }}" {{ $attributes }} @required($wajib)>
    @endif
    @error($nama)
        <div class="mt-1 text-[12px] text-red-700">{{ $message }}</div>
    @enderror
</label>
