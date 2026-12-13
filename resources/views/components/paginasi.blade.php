@props(['daftar', 'ukuran'])
@php
    $pg = $daftar->currentPage();
    $akhir = $daftar->lastPage();
    $nomor = collect(range(1, $akhir))->filter(fn ($n) => $akhir <= 7 || $n === 1 || $n === $akhir || abs($n - $pg) <= 1)->values();
@endphp
<div class="sheet flex flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-2.5">
    <label class="flex items-center gap-2 text-[13px]">
        Tampilkan
        <select class="sel2" aria-label="Jumlah data per halaman" onchange="location.href = this.value">
            @foreach ([5, 10, 25, 50, 100] as $n)
                <option value="{{ request()->fullUrlWithQuery(['ukuran' => $n, 'page' => 1]) }}" @selected($ukuran === $n)>{{ $n }}</option>
            @endforeach
        </select>
        data per halaman
    </label>
    <span class="muted text-[13px]">{{ $daftar->total() ? "Menampilkan {$daftar->firstItem()}–{$daftar->lastItem()} dari {$daftar->total()} data" : 'Tidak ada data' }}</span>
    <div class="flex flex-wrap items-center gap-1.5">
        <a @class(['pg', 'off' => $pg === 1]) href="{{ $daftar->url(1) }}" aria-label="Halaman pertama">«</a>
        <a @class(['pg', 'off' => $pg === 1]) href="{{ $daftar->url(max(1, $pg - 1)) }}">‹ Sebelumnya</a>
        @foreach ($nomor as $i => $n)
            @if ($i && $n - $nomor[$i - 1] > 1)
                <span class="pg gap">…</span>
            @endif
            <a @class(['pg', 'on' => $n === $pg]) href="{{ $daftar->url($n) }}">{{ $n }}</a>
        @endforeach
        <a @class(['pg', 'off' => $pg === $akhir]) href="{{ $daftar->url(min($akhir, $pg + 1)) }}">Berikutnya ›</a>
        <a @class(['pg', 'off' => $pg === $akhir]) href="{{ $daftar->url($akhir) }}" aria-label="Halaman terakhir">»</a>
    </div>
</div>
