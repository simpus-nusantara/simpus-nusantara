@props(['label'])
<div class="grid items-start gap-x-6 gap-y-1.5 py-2.5 md:grid-cols-[minmax(160px,240px)_minmax(0,1fr)]">
    <div class="lbl pt-3">{{ $label }}</div>
    <div {{ $attributes }}>{{ $slot }}</div>
</div>
