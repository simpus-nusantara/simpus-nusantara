@php($rp = fn (int $n) => 'Rp '.number_format($n, 0, ',', '.'))
<x-layouts.kasir title="Antrean Pembayaran — Kasir" halaman="Antrean Pembayaran">
    <x-pesan />
    <main class="flex flex-col gap-4 p-6">
        <div class="flex flex-wrap gap-3 text-[13.5px]">
            <div class="rounded-lg border border-[#D9DFE5] bg-white px-4 py-2"><span class="muted">Menunggu bayar</span> <b class="text-[18px]">{{ $daftar->count() }}</b></div>
            <div class="rounded-lg border border-[#D9DFE5] bg-white px-4 py-2"><span class="muted">Transaksi hari ini</span> <b class="text-[18px]">{{ $jumlahHariIni }}</b></div>
            <div class="rounded-lg border border-[#D9DFE5] bg-white px-4 py-2"><span class="muted">Diterima hari ini</span> <b class="text-[18px]">{{ $rp($totalHariIni) }}</b></div>
        </div>

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(300px,1fr)_minmax(380px,1.3fr)]">
            <div class="overflow-hidden rounded-lg border border-[#D9DFE5] bg-white">
                <div class="border-b border-[#D9DFE5] bg-[#F7F8FA] px-4 py-3 font-bold">Menunggu Pembayaran</div>
                @forelse ($daftar as $k)
                    <a href="{{ route('kasir.antrean', ['id' => $k->id]) }}" @class(['block border-b border-[#EDF0F2] px-4 py-3 no-underline', 'bg-[#F1F9F4]' => $dipilih?->id === $k->id])>
                        <div class="flex items-center justify-between"><b>{{ $k->pasien->nama }}</b><b>{{ $rp($k->pemeriksaan->tagihan()) }}</b></div>
                        <div class="muted text-[12.5px]">{{ $k->no_antrean }} · {{ $k->pasien->no_rm }} · {{ $k->poli->nama }}</div>
                    </a>
                @empty
                    <div class="muted p-7 text-center">Tidak ada pasien yang menunggu pembayaran.</div>
                @endforelse
            </div>

            <div class="rounded-lg border border-[#D9DFE5] bg-white p-5">
                @if ($dipilih)
                    <h3 class="m-0">{{ $dipilih->pasien->nama }} ({{ $dipilih->pasien->no_rm }})</h3>
                    <div class="muted mb-3 text-[13px]">{{ $dipilih->no_antrean }} · {{ $dipilih->poli->nama }} · {{ $dipilih->nakes?->nama ?? '—' }}</div>
                    <x-panggil-loket :kunjungan="$dipilih" tujuan="Kasir" class="mb-3" />
                    <table class="w-full text-left text-[13.5px]">
                        <thead class="bg-[#F7F8FA]"><tr><th class="px-3 py-2">Rincian</th><th class="px-3 py-2 text-right">Tarif</th><th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2 text-right">Subtotal</th></tr></thead>
                        <tbody>
                            @foreach ($rincian as $r)
                                <tr class="border-t border-[#EDF0F2]"><td class="px-3 py-2">{{ $r['nama'] }} <span class="muted text-[12px]">{{ $r['jenis'] }}</span></td><td class="px-3 py-2 text-right">{{ $rp($r['tarif']) }}</td><td class="px-3 py-2 text-right">{{ $r['qty'] }}</td><td class="px-3 py-2 text-right">{{ $rp($r['subtotal']) }}</td></tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr class="border-t-2 border-[#D9DFE5]"><td colspan="3" class="px-3 py-2 text-right font-bold">Total</td><td class="px-3 py-2 text-right text-[16px] font-bold">{{ $rp($total) }}</td></tr></tfoot>
                    </table>

                    <form method="POST" action="{{ route('kasir.bayar', $dipilih->id) }}" class="mt-4 flex flex-col gap-3" x-data="{ metode: 'Tunai', diterima: '', total: {{ $total }}, sibuk: false }" @submit="sibuk = true">
                        @csrf
                        <fieldset class="m-0 flex flex-wrap gap-2 border-0 p-0">
                            <legend class="mb-1 font-bold">Cara bayar</legend>
                            @foreach ($metode as $m)
                                <label class="cursor-pointer"><input type="radio" class="peer sr-only" name="metode" value="{{ $m }}" x-model="metode"><span class="inline-block rounded-full border border-[#BCC6CF] px-4 py-1.5 peer-checked:border-[#0F5C2E] peer-checked:bg-[#0F5C2E] peer-checked:text-white peer-focus-visible:outline-2">{{ $m }}</span></label>
                            @endforeach
                        </fieldset>
                        <div x-show="metode === 'Tunai'" class="flex flex-col gap-2">
                            <label for="dibayar" class="font-bold">Uang diterima (Rp)</label>
                            <input id="dibayar" type="number" min="0" name="dibayar" class="inp" x-model="diterima" :required="metode === 'Tunai'" :disabled="metode !== 'Tunai'" inputmode="numeric">
                            <div class="flex flex-wrap gap-2">
                                <button type="button" class="btn sm" @click="diterima = total">Uang pas</button>
                                @foreach ([50000, 100000] as $n)<button type="button" class="btn sm" @click="diterima = {{ $n }}">{{ $rp($n) }}</button>@endforeach
                            </div>
                            <div class="text-[15px]" x-show="diterima !== ''">Kembalian: <b x-text="'Rp ' + Math.max(0, diterima - total).toLocaleString('id-ID')"></b>
                                <span class="text-[#B42318]" x-show="diterima < total"> — uang kurang</span></div>
                        </div>
                        <div x-show="metode !== 'Tunai'" class="muted text-[13px]">Pembayaran non-tunai dicatat pas sesuai total tagihan.</div>
                        <button class="btn p self-start" :disabled="sibuk || (metode === 'Tunai' && diterima < total)"><i class="fa-solid fa-cash-register" aria-hidden="true"></i> Bayar &amp; Cetak Kwitansi</button>
                    </form>
                @else
                    <div class="muted p-8 text-center">Pilih pasien di sebelah kiri untuk memproses pembayaran.</div>
                @endif
            </div>
        </div>
    </main>
</x-layouts.kasir>
