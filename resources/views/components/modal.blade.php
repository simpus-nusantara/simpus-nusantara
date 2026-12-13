{{-- Dibuka dari halaman: x-data="{ buka: false }" lalu <x-modal show="buka" title="..."> --}}
@props(['show', 'title'])
<div class="ov !fixed z-50" x-show="{{ $show }}" x-cloak @keydown.escape.window="{{ $show }} = false">
    <div class="mod" role="dialog" aria-modal="true" aria-label="{{ $title }}">
        <div class="mh">
            <span>{{ $title }}</span>
            <x-button class="sm" @click="{{ $show }} = false" aria-label="Tutup">&times;</x-button>
        </div>
        <div class="mb">{{ $slot }}</div>
        @isset($footer)
            <div class="mf">{{ $footer }}</div>
        @endisset
    </div>
</div>
