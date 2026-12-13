@php($rp = fn (int $n) => 'Rp '.number_format($n, 0, ',', '.'))
<x-layouts.kasir title="Tutup Kasir — Kasir" halaman="Tutup Kasir">
    <x-pesan />
    <main class="flex flex-col gap-4 p-6">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <label class="text-[13px]">Tanggal<input type="date" name="tanggal" value="{{ $tanggal }}" class="inp" onchange="this.form.submit()"></label>
            @if ($pilihanKasir->isNotEmpty())
                <label class="text-[13px]">Kasir
                    <select name="kasir" class="inp" onchange="this.form.submit()">@foreach ($pilihanKasir as $u)<option value="{{ $u->id }}" @selected($kasir->id === $u->id)>{{ $u->nama }}</option>@endforeach</select></label>
            @endif
        </form>

        <div class="rounded-lg border border-[#D9DFE5] bg-white p-5">
            <div class="mb-3 flex flex-wrap items-center gap-3">
                <h2 class="m-0 text-[18px] font-semibold">Rekap {{ \Illuminate\Support\Carbon::parse($tanggal)->translatedFormat('d F Y') }} — {{ $kasir->nama }}</h2>
                @if ($tutup)<span class="badge b-g"><i class="fa-solid fa-lock" aria-hidden="true"></i> Kas sudah ditutup {{ $tutup->ditutup_at->format('d-m-Y H:i') }}</span>@endif
            </div>
            @php($r = $tutup ? ['jumlah' => $tutup->jumlah_transaksi, 'batal' => $tutup->jumlah_batal, 'total' => $tutup->total, 'per_metode' => $tutup->per_metode] : $rekap)
            <table class="w-full max-w-[560px] text-left text-[13.5px]">
                <thead class="bg-[#F7F8FA]"><tr><th class="px-3 py-2">Cara bayar</th><th class="px-3 py-2 text-right">Transaksi</th><th class="px-3 py-2 text-right">Jumlah</th></tr></thead>
                <tbody>
                    @foreach ($r['per_metode'] as $m => $v)
                        <tr class="border-t border-[#EDF0F2]"><td class="px-3 py-2">{{ $m }}</td><td class="px-3 py-2 text-right">{{ $v['jumlah'] }}</td><td class="px-3 py-2 text-right">{{ $rp($v['total']) }}</td></tr>
                    @endforeach
                </tbody>
                <tfoot><tr class="border-t-2 border-[#D9DFE5] font-bold"><td class="px-3 py-2">Total</td><td class="px-3 py-2 text-right">{{ $r['jumlah'] }}</td><td class="px-3 py-2 text-right">{{ $rp($r['total']) }}</td></tr></tfoot>
            </table>
            <p class="muted mb-0 text-[13px]">{{ $r['batal'] }} pembayaran dibatalkan pada tanggal ini (tidak dihitung).</p>
        </div>

        <div class="rounded-lg border border-[#D9DFE5] bg-white p-5">
            @php($tunaiSistem = (int) ($r['per_metode']['Tunai']['total'] ?? 0))
            @if ($tutup)
                <h2 class="mt-0 text-[18px] font-semibold">Hasil penutupan kas</h2>
                <dl class="grid gap-4 text-[14px] sm:grid-cols-3">
                    <div><dt class="muted text-[12.5px]">Tunai menurut sistem</dt><dd class="m-0 text-[18px] font-bold">{{ $rp($tutup->tunai_sistem) }}</dd></div>
                    <div><dt class="muted text-[12.5px]">Tunai dihitung fisik</dt><dd class="m-0 text-[18px] font-bold">{{ $rp($tutup->tunai_fisik) }}</dd></div>
                    <div><dt class="muted text-[12.5px]">Selisih</dt><dd @class(['m-0 text-[18px] font-bold', 'text-[#B42318]' => $tutup->selisih !== 0])>{{ $tutup->selisih > 0 ? '+' : '' }}{{ $rp($tutup->selisih) }}</dd></div>
                </dl>
                @if ($tutup->catatan)<p class="mb-0">Catatan: {{ $tutup->catatan }}</p>@endif
            @else
                <h2 class="mt-0 text-[18px] font-semibold">Tutup kas</h2>
                <form method="POST" action="{{ route('kasir.tutup.simpan') }}" class="flex flex-col gap-3" x-data="{ fisik: '', sistem: {{ $tunaiSistem }}, sibuk: false }" @submit="sibuk = true; return confirm('Tutup kas untuk tanggal ini? Setelah ditutup, pembayaran pada tanggal ini tidak bisa dibatalkan.')">
                    @csrf
                    <input type="hidden" name="tanggal" value="{{ $tanggal }}">
                    @if (! $kasir->is(auth()->user()))<input type="hidden" name="kasir" value="{{ $kasir->id }}">@endif
                    <div>Uang tunai seharusnya ada di laci: <b>{{ $rp($tunaiSistem) }}</b></div>
                    <div class="max-w-[320px]"><label for="tunai_fisik" class="font-bold">Uang tunai yang dihitung (Rp) <span class="text-[#B42318]">*</span></label>
                        <input id="tunai_fisik" type="number" min="0" name="tunai_fisik" class="inp" x-model="fisik" required inputmode="numeric"></div>
                    <div x-show="fisik !== ''">Selisih: <b :class="fisik - sistem !== 0 && 'text-[#B42318]'" x-text="(fisik - sistem > 0 ? '+' : '') + 'Rp ' + (fisik - sistem).toLocaleString('id-ID')"></b></div>
                    <div class="max-w-[560px]"><label for="catatan" class="font-bold">Catatan</label><input id="catatan" name="catatan" class="inp" maxlength="500" placeholder="mis. selisih karena uang kembalian"></div>
                    <button class="btn p self-start" :disabled="sibuk"><i class="fa-solid fa-lock" aria-hidden="true"></i> Tutup Kas</button>
                </form>
            @endif
        </div>

        @if ($riwayat->isNotEmpty())
            <div class="overflow-x-auto rounded-lg border border-[#D9DFE5] bg-white">
                <div class="border-b border-[#D9DFE5] bg-[#F7F8FA] px-4 py-3 font-bold">Riwayat penutupan kas</div>
                <table class="w-full text-left text-[13.5px]">
                    <thead><tr><th class="px-4 py-2">Tanggal</th><th class="px-4 py-2">Kasir</th><th class="px-4 py-2 text-right">Transaksi</th><th class="px-4 py-2 text-right">Total</th><th class="px-4 py-2 text-right">Selisih tunai</th></tr></thead>
                    <tbody>@foreach ($riwayat as $t)
                        <tr class="border-t border-[#EDF0F2]"><td class="px-4 py-2"><a href="{{ route('kasir.tutup', array_filter(['tanggal' => $t->tanggal->toDateString(), 'kasir' => $t->user_id !== auth()->id() ? $t->user_id : null])) }}">{{ $t->tanggal->format('d-m-Y') }}</a></td><td class="px-4 py-2">{{ $t->kasir }}</td><td class="px-4 py-2 text-right">{{ $t->jumlah_transaksi }}</td><td class="px-4 py-2 text-right">{{ $rp($t->total) }}</td><td @class(['px-4 py-2 text-right', 'text-[#B42318] font-bold' => $t->selisih !== 0])>{{ $t->selisih > 0 ? '+' : '' }}{{ $rp($t->selisih) }}</td></tr>
                    @endforeach</tbody>
                </table>
            </div>
        @endif
    </main>
</x-layouts.kasir>
