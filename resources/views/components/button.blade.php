@props(['variant' => null, 'type' => 'button'])
<button {{ $attributes->class(['btn', 'p' => $variant === 'primary', 'd' => $variant === 'danger'])->merge(['type' => $type]) }}>{{ $slot }}</button>
