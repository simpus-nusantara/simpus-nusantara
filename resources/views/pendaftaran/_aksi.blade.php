@php
    // Satu aksi baris: tombol biasa, atau butir menu titik tiga bila $menu.
    $kelas = $menu
        ? 'flex w-full cursor-pointer appearance-none items-center gap-3 rounded-none border-0 bg-transparent px-4 py-2 text-left font-[inherit] text-[14px] leading-5 no-underline shadow-none outline-none transition-colors focus-visible:bg-[#F2ECF0] '.(! empty($a['bahaya']) ? 'text-[#B42318] hover:bg-[#FDECEA]' : 'text-[#1F2933] hover:bg-[#F2ECF0]')
        : 'btn sm '.(! empty($a['p']) ? 'p' : '').(! empty($a['bahaya']) ? ' d' : '');
    // Aksi alur tahap tidak membawa ikon sendiri; ikonnya mengikuti labelnya.
    $ikonAlur = ['Check-in' => 'fa-right-to-bracket', 'Tidak Hadir' => 'fa-user-slash', 'Panggil' => 'fa-bullhorn', 'Panggil Asesmen' => 'fa-bullhorn', 'Asesmen Selesai' => 'fa-circle-check', 'Isi Asesmen' => 'fa-clipboard-list'];
    $nama = $a['ikon'] ?? ($ikonAlur[$a['label']] ?? null);
    $ikon = $nama ? '<i class="fa-solid '.$nama.($menu ? ' w-4 shrink-0 text-center '.(! empty($a['bahaya']) ? 'text-[#B42318]' : 'text-[#714B67]') : '').'" aria-hidden="true"></i>' : '';
@endphp
@if ($a['jenis'] === 'link')
    <a class="{{ $kelas }}" href="{{ $a['href'] }}" @if (! empty($a['baru'])) target="_blank" rel="noopener" @endif @if ($menu) role="menuitem" @endif>{!! $ikon !!} {{ $a['label'] }}</a>
@elseif ($a['jenis'] === 'klik')
    <button type="button" class="{{ $kelas }}" @click="{!! $a['klik'] !!}" @if ($menu) role="menuitem" @endif>{!! $ikon !!} {{ $a['label'] }}</button>
@else
    <form method="POST" action="{{ $a['url'] }}" class="m-0">
        @csrf
        @foreach ($a['isi'] as $nama => $nilai)
            <input type="hidden" name="{{ $nama }}" value="{{ $nilai }}">
        @endforeach
        <button type="submit" class="{{ $kelas }}" @if ($menu) role="menuitem" @endif>{!! $ikon !!} {{ $a['label'] }}</button>
    </form>
@endif
