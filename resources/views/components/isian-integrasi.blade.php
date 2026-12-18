{{-- Satu isian: pilihan, teks, atau rahasia (nilai tersimpan tidak pernah dikirim bersama halaman). --}}
@props(['nama', 'label' => null, 'integrasi', 'jenis', 'sub' => false])
@php
    $spec = \App\Models\Integrasi::SPEC[$jenis];
    $opsi = ['status' => ['Nonaktif', 'Aktif'], 'environment' => $spec['environment']][$nama] ?? null;
    $rahasia = $spec['rahasia'][$nama] ?? null;
    $teks = $label ?? $rahasia[0] ?? ($spec['tambahan'][$nama][0] ?? null) ?? ($nama === 'status' ? $spec['status'] : ($nama === 'environment' ? 'Environment' : $spec['id'][1]));
    $galat = $errors->first($rahasia ? "rahasia.{$nama}" : $nama);
    $terisi = $rahasia && ($integrasi->rahasia[$nama] ?? '') !== '';
@endphp
<div>
    @if ($sub)
        <div class="muted mb-1 text-[12px] font-semibold">{{ $teks }}</div>
    @endif
    @if ($opsi)
        <select @class(['inp', 'bad' => $galat]) name="{{ $nama }}" aria-label="{{ $teks }}">
            @foreach ($opsi as $o)
                <option @selected(old($nama, $integrasi->pengaturan[$nama] ?? $opsi[0]) === $o)>{{ $o }}</option>
            @endforeach
        </select>
    @elseif ($rahasia)
        <div class="relative" x-data="rahasia(@js(route('integrasi.rahasia', [$jenis, $nama])), @js(\App\Models\Integrasi::MASK))">
            <input @class(['inp !pr-[140px]', 'bad' => $galat]) :type="tampak ? 'text' : 'password'" name="rahasia[{{ $nama }}]" x-ref="isian" aria-label="{{ $teks }}" autocomplete="new-password"
                @if ($terisi) data-tersimpan="1" value="{{ \App\Models\Integrasi::MASK }}" @focus="kosongkan()" @blur="pulihkan()" @else placeholder="{{ $rahasia[1] }}" @endif>
            <button type="button" class="absolute top-1/2 right-2 -translate-y-1/2 cursor-pointer border-0 bg-white px-2 py-1.5 text-[13px] font-semibold text-utama" @click="lihat()">
                <i class="fa-solid" :class="tampak ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true"></i> <span x-text="tampak ? 'Sembunyikan' : 'Tampilkan'">Tampilkan</span>
            </button>
        </div>
    @else
        <input @class(['inp', 'bad' => $galat]) name="{{ $nama }}" value="{{ old($nama, $integrasi->pengaturan[$nama] ?? '') }}" placeholder="{{ $spec['tambahan'][$nama][1] ?? $spec['id'][2] }}" aria-label="{{ $teks }}">
    @endif
    @if ($galat)
        <div class="mt-1 text-[12.5px] text-[#B42318]">{{ $galat }}</div>
    @endif
</div>
