@props(['kunci', 'urut', 'arah'])
<div class="gh">
    <a class="hs" href="{{ request()->fullUrlWithQuery(['urut' => $kunci, 'arah' => $urut === $kunci && $arah === 'asc' ? 'desc' : 'asc', 'page' => 1]) }}">
        {{ $slot }}<span aria-hidden="true">{{ $urut === $kunci ? ($arah === 'asc' ? '▲' : '▼') : '↕' }}</span>
    </a>
</div>
