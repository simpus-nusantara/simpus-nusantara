<x-layouts.lain-lain title="Log Aktivitas (Jejak Audit)" halaman="Log Aktivitas">
    <form class="flex flex-wrap items-center gap-3 border-b border-[#D9DFE5] bg-white px-6 py-3" method="GET" action="{{ route('log') }}">
        <div class="search !ml-0 !flex-[0_1_420px]"><input class="sin" name="q" value="{{ $q }}" placeholder="Cari pengguna atau entitas…" aria-label="Cari log"></div>
        <select class="btn" name="aksi" aria-label="Filter aksi" onchange="this.form.submit()">
            <option value="">Semua aksi</option>
            @foreach (\App\Models\AuditLog::AKSI as $kode => [$label])
                <option value="{{ $kode }}" @selected($aksi === $kode)>{{ $label }}</option>
            @endforeach
        </select>
        <x-button type="submit" class="sm">Cari</x-button>
        <span class="muted ml-auto">{{ $daftar->total() === 0 ? '0 data' : $daftar->firstItem().'–'.$daftar->lastItem().' / '.$daftar->total() }}</span>
        @if ($daftar->previousPageUrl())
            <a class="btn sm" href="{{ $daftar->previousPageUrl() }}">‹ Sebelumnya</a>
        @endif
        @if ($daftar->nextPageUrl())
            <a class="btn sm" href="{{ $daftar->nextPageUrl() }}">Berikutnya ›</a>
        @endif
    </form>
    <main class="flex flex-col gap-3 px-6 py-4">
        <x-table class="min-w-[920px]">
            <x-slot:head>
                <th>Waktu</th><th>Pengguna</th><th>Peran</th><th>Aksi</th><th>Entitas</th><th>ID</th><th>IP</th>
            </x-slot:head>
            @forelse ($daftar as $baris)
                @php([$label, $warna] = \App\Models\AuditLog::AKSI[$baris->aksi] ?? [$baris->aksi, 'n'])
                <tr>
                    <td>{{ $baris->waktu->timezone($zona)->translatedFormat('j M Y H.i.s') }}</td>
                    <td>{{ $baris->user?->nama ?? 'Sistem' }}</td>
                    <td>{{ $baris->user?->peran->label() ?? '—' }}</td>
                    <td><x-badge :color="$warna">{{ $label }}</x-badge></td>
                    <td>{{ $baris->entitas }}</td>
                    <td>{{ $baris->entitas_id ?? '—' }}</td>
                    <td>{{ $baris->ip ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted py-7 text-center">Tidak ada catatan yang cocok.</td></tr>
            @endforelse
        </x-table>
        <div class="alert b">Log bersifat tambah-saja: tidak ada yang bisa mengubah atau menghapusnya, termasuk Admin.</div>
    </main>
</x-layouts.lain-lain>
