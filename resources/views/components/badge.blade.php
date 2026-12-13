@props(['color' => 'n'])
<span {{ $attributes->class(['badge', 'b-'.$color]) }}>{{ $slot }}</span>
