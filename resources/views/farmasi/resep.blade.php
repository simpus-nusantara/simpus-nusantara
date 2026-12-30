<x-layouts.farmasi title="Resep Masuk — Farmasi & Stok">
    <div class="cp"><span class="crumb">Farmasi / <b>Antrean Resep</b></span><span class="muted ml-auto">{{ $daftar->count() }} resep</span></div>
    <x-pesan />
    <main class="grid items-start gap-4 p-6 lg:grid-cols-[minmax(300px,1fr)_minmax(360px,1.3fr)]">
        <div class="overflow-hidden rounded-lg border border-[#D9DFE5] bg-white">
            <div class="border-b border-[#D9DFE5] bg-[#F7F8FA] px-4 py-3 font-bold">Daftar Resep</div>
            @forelse ($daftar as $p)
                @php($k = $p->kunjungan)
                <a href="{{ route('farmasi.resep', ['id' => $p->id]) }}" @class(['block border-b border-[#EDF0F2] px-4 py-3 no-underline', 'bg-[#F1F9F4]' => $dipilih?->id === $p->id])>
                    <div class="flex items-center justify-between"><b>{{ $k->pasien->nama }}</b>
                        <span @class(['badge', 'b-g' => $p->obat_diserahkan_at, 'b-o' => ! $p->obat_diserahkan_at])>{{ $p->obat_diserahkan_at ? 'Diserahkan' : 'Menunggu' }}</span></div>
                    <div class="muted text-[12.5px]">{{ $k->tanggal->format('d-m-Y') }} · {{ $k->no_antrean }} · {{ $k->poli->nama }} · {{ count($p->resep) }} item obat</div>
                </a>
            @empty
                <div class="muted p-7 text-center">Belum ada resep masuk.</div>
            @endforelse
        </div>

        <div class="rounded-lg border border-[#D9DFE5] bg-white p-5">
            @if ($dipilih)
                @php($k = $dipilih->kunjungan)
                <h3 class="m-0">{{ $k->pasien->nama }} ({{ $k->pasien->no_rm }})</h3>
                <div class="muted mb-3 text-[13px]">{{ $k->poli->nama }} · {{ $k->jaminan }} · {{ $k->tanggal->format('d-m-Y') }}</div>
                @if ($k->tahap === \App\Enums\TahapKunjungan::Farmasi)
                    <x-panggil-loket :kunjungan="$k" tujuan="Farmasi" class="mb-3" />
                @endif
                @if ($k->pasien->alergi)
                    <div class="alert r mb-3"><span><b>Peringatan Alergi:</b> {{ $k->pasien->alergi }}</span></div>
                @endif
                <table class="w-full text-left text-[13.5px]">
                    <thead class="bg-[#F7F8FA]"><tr><th class="px-3 py-2">Obat</th><th class="px-3 py-2 text-right">Qty</th><th class="px-3 py-2">Aturan Pakai</th></tr></thead>
                    <tbody>
                        @foreach ($dipilih->resep as $r)
                            <tr class="border-t border-[#EDF0F2]"><td class="px-3 py-2"><b>{{ $r['nama'] }}</b></td><td class="px-3 py-2 text-right">{{ $r['qty'] }}</td><td class="px-3 py-2">{{ $r['aturan'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="mt-4">
                    @if ($dipilih->obat_diserahkan_at)
                        <span class="badge b-g"><i class="fa-solid fa-check" aria-hidden="true"></i> Obat sudah diserahkan</span>
                    @else
                        <form method="POST" action="{{ route('farmasi.resep.serah', $dipilih->id) }}" x-data="{ sibuk: false }" @submit="sibuk = true">
                            @csrf
                            <button class="btn p" :disabled="sibuk"><i class="fa-solid fa-hand-holding-medical" aria-hidden="true"></i> Serahkan Obat &amp; Potong Stok</button>
                        </form>
                    @endif
                </div>
            @else
                <div class="muted p-8 text-center">Pilih resep di sebelah kiri untuk melihat rincian &amp; menyerahkan obat.</div>
            @endif
        </div>
    </main>
</x-layouts.farmasi>
