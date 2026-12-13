@php
    $th = $layar ? 'border border-[#E1E5EA] bg-[#F8F9FA] px-2 py-2 text-left text-[13px]' : '';
    $td = $layar ? 'border border-[#E1E5EA] px-2 py-1.5' : '';
    $kolom = $lap['kolom'];
    $jumlah = [];
    if (! empty($lap['jumlah'])) {
        foreach ($lap['baris'] as $r) { foreach ($r as $i => $v) { if ($i >= 2 && is_numeric($v)) { $jumlah[$i] = ($jumlah[$i] ?? 0) + $v; } } }
    }
@endphp
<table class="{{ $layar ? 'w-full min-w-[720px] border-collapse text-[14px]' : '' }}">
    <thead><tr>@foreach ($kolom as $k)<th class="{{ $th }}">{{ $k }}</th>@endforeach</tr></thead>
    <tbody>
        @forelse ($lap['baris'] as $r)
            @if (($r[0] ?? null) === 'h')
                <tr class="sh"><th colspan="{{ count($kolom) }}" class="{{ $th }}">{{ $r[1] }}</th></tr>
            @else
                <tr>@foreach ($r as $i => $v)<td class="{{ $td }} {{ is_numeric($v) && $i > 0 ? 'text-right' : '' }}">{{ $v }}</td>@endforeach</tr>
            @endif
        @empty
            <tr><td colspan="{{ count($kolom) }}" class="{{ $td }}">Tidak ada data pada periode ini.</td></tr>
        @endforelse
        @if ($jumlah)
            <tr><th colspan="2" class="{{ $th }}">JUMLAH</th>@for ($i = 2; $i < count($kolom); $i++)<th class="{{ $th }} text-right">{{ $jumlah[$i] ?? 0 }}</th>@endfor</tr>
        @endif
    </tbody>
</table>
@if (! empty($lap['catatan']))<p class="{{ $layar ? 'mt-2 text-[12px] text-[#6B7280]' : '' }}" style="{{ $layar ? '' : 'font-size:10px;margin-top:4px' }}">{{ $lap['catatan'] }}</p>@endif
