<x-layouts.lain-lain title="Audit Trail — Data Terhapus" halaman="Audit Trail">
    <form class="flex flex-wrap items-center gap-3 border-b border-[#D9DFE5] bg-white px-6 py-3" method="GET" action="{{ route('audit') }}">
        <input type="hidden" name="jenis" value="{{ $jenis }}">
        <div class="search !ml-0 !flex-[0_1_420px]">
            <input class="sin" name="q" value="{{ $q }}" placeholder="Cari {{ mb_strtolower($label) }} yang terhapus…" aria-label="Cari data terhapus">
            <button type="submit" class="border-0 bg-transparent" aria-label="Cari"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>
        </div>
    </form>
    <nav class="tbar">
        @foreach ($tabs as $i => $t)
            <a @class(['tb', 'up', 'on' => $kunci[$i] === $jenis]) href="{{ route('audit', ['jenis' => $kunci[$i]]) }}">{{ $t['label'] }}<span class="n">{{ $t['jumlah'] }}</span></a>
        @endforeach
    </nav>
    <main class="flex flex-col gap-3 px-6 py-4">
        <x-pesan />
        <x-table class="min-w-[760px]">
            <x-slot:head>
                <th>Nama</th><th>Kode / Nomor</th><th>Dihapus pada</th><th class="text-right">Aksi</th>
            </x-slot:head>
            @forelse ($daftar as $baris)
                <tr>
                    <td class="font-medium">{{ $baris->getAttribute($nama) }}</td>
                    <td>{{ $baris->getAttribute($kode) ?: '—' }}</td>
                    <td>{{ $baris->updated_at?->timezone($zona)->translatedFormat('j M Y H.i') }}</td>
                    <td class="text-right">
                        <form method="POST" action="{{ route($rute, $baris->getKey()) }}">
                            @csrf
                            <button type="submit" class="btn sm"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Pulihkan</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted py-7 text-center">Tidak ada data {{ mb_strtolower($label) }} yang terhapus.</td></tr>
            @endforelse
        </x-table>
        <x-paginasi :daftar="$daftar" :ukuran="$ukuran" />
        <div class="alert b">Data tidak dihapus permanen: yang sudah dipakai diarsipkan, dan bisa dipulihkan dari sini. Setiap pemulihan tercatat di Log Aktivitas.</div>
    </main>
</x-layouts.lain-lain>
