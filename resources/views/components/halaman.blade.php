@props(['daftar'])
<span class="muted ml-auto">{{ $daftar->total() === 0 ? '0 data' : $daftar->firstItem().'–'.$daftar->lastItem().' / '.$daftar->total() }}</span>
@if ($daftar->previousPageUrl())
    <a class="btn sm" href="{{ $daftar->previousPageUrl() }}">‹ Sebelumnya</a>
@endif
@if ($daftar->nextPageUrl())
    <a class="btn sm" href="{{ $daftar->nextPageUrl() }}">Berikutnya ›</a>
@endif
