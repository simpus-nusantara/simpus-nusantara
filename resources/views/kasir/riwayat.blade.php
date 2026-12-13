@php($rp = fn (int $n) => 'Rp '.number_format($n, 0, ',', '.'))
<x-layouts.kasir title="Riwayat Pembayaran — Kasir" halaman="Riwayat Pembayaran">
    <x-pesan />
    <main class="flex flex-col gap-4 p-6" x-data="{ batal: null }">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <label class="text-[13px]">Dari<input type="date" name="dari" value="{{ $dari }}" class="inp"></label>
            <label class="text-[13px]">Sampai<input type="date" name="sampai" value="{{ $sampai }}" class="inp"></label>
            <label class="text-[13px]">Cara bayar
                <select name="metode" class="inp"><option value="">Semua</option>@foreach ($metodeAda as $m)<option @selected($metode === $m)>{{ $m }}</option>@endforeach</select></label>
            <label class="text-[13px]">Status
                <select name="status" class="inp"><option value="">Semua</option><option value="lunas" @selected($status === 'lunas')>Lunas</option><option value="batal" @selected($status === 'batal')>Dibatalkan</option></select></label>
            <input type="search" name="q" value="{{ $q }}" class="inp !w-[260px]" placeholder="Cari kwitansi, nama, atau No. RM…" aria-label="Cari">
            <button class="btn p">Terapkan</button>
            <a class="btn" href="{{ route('kasir.riwayat', ['dari' => '', 'sampai' => '']) }}">Semua tanggal</a>
        </form>
        <div class="text-[13.5px]"><span class="muted">Transaksi berlaku:</span> <b>{{ $jumlah }}</b> · <span class="muted">Total:</span> <b>{{ $rp($total) }}</b></div>

        <div class="overflow-x-auto rounded-lg border border-[#D9DFE5] bg-white">
            <table class="w-full text-left text-[13.5px]">
                <thead class="bg-[#F7F8FA]"><tr><th class="px-4 py-3">No. Kwitansi</th><th class="px-4 py-3">Waktu</th><th class="px-4 py-3">Pasien</th><th class="px-4 py-3">Cara bayar</th><th class="px-4 py-3 text-right">Total</th><th class="px-4 py-3">Kasir</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr></thead>
                <tbody>
                    @forelse ($daftar as $b)
                        <tr class="border-t border-[#EDF0F2]">
                            <td class="px-4 py-3 font-semibold">{{ $b->no_kwitansi }}</td>
                            <td class="px-4 py-3">{{ $b->dibayar_at->format('d-m-Y H:i') }}</td>
                            <td class="px-4 py-3">{{ $b->pasien->nama }}<div class="muted text-[12px]">{{ $b->pasien->no_rm }}</div></td>
                            <td class="px-4 py-3">{{ $b->metode }}</td>
                            <td class="px-4 py-3 text-right">{{ $rp($b->total) }}</td>
                            <td class="px-4 py-3">{{ $b->kasir ?: '—' }}</td>
                            <td class="px-4 py-3">
                                @if ($b->batal_at)<span class="badge b-r" title="{{ $b->batal_alasan }} (oleh {{ $b->batal_oleh }})">Dibatalkan</span>@else<span class="badge b-g">Lunas</span>@endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a class="btn sm" href="{{ route('kasir.kwitansi', $b->id) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i> Cetak</a>
                                @if ($bolehBatal && ! $b->batal_at)
                                    <button type="button" class="btn sm d" @click="batal = { id: '{{ $b->id }}', no: '{{ $b->no_kwitansi }}' }">Batalkan</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="muted p-8 text-center">Tidak ada pembayaran pada filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-paginasi :daftar="$daftar" :ukuran="$ukuran" />

        @if ($bolehBatal)
            <div class="ov !fixed z-50" x-show="batal" x-cloak @keydown.escape.window="batal = null">
                <div class="mod !max-w-[480px]" role="dialog" aria-modal="true" aria-label="Batalkan pembayaran">
                    <div class="mh"><span>Batalkan <span x-text="batal?.no"></span></span><button type="button" class="btn sm" @click="batal = null" aria-label="Tutup">&times;</button></div>
                    <form method="POST" :action="`{{ url('kasir/pembayaran') }}/${batal?.id}/batal`">
                        @csrf
                        <div class="mb !flex-col gap-3">
                            <p class="m-0">Kwitansi tetap tersimpan berstatus <b>Dibatalkan</b>, dan pasien kembali ke antrean pembayaran untuk dibayar ulang. Tindakan ini tercatat di audit log.</p>
                            <label for="alasan" class="font-bold">Alasan pembatalan <span class="text-[#B42318]">*</span></label>
                            <textarea id="alasan" name="alasan" class="inp" rows="3" maxlength="255" minlength="5" required></textarea>
                        </div>
                        <div class="mf justify-end"><button type="button" class="btn" @click="batal = null">Kembali</button><button class="btn p">Batalkan Pembayaran</button></div>
                    </form>
                </div>
            </div>
        @endif
    </main>
</x-layouts.kasir>
