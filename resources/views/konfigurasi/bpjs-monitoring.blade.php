<x-layouts.pengaturan title="Monitoring PCare">
    <main class="flex min-w-0 flex-1 flex-col gap-[18px] px-6 py-5">
        <x-pesan />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <h1 class="m-0 text-base font-bold">Pengiriman PCare &amp; Antrean FKTP</h1>
                <a href="{{ route('integrasi.edit', 'bpjs') }}" class="badge b-g no-underline">Pengaturan BPJS &rsaquo;</a>
            </div>
            <form method="GET" action="{{ route('bpjsmon.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="date" name="dari" value="{{ $dari }}" class="rounded-lg border border-[#D9DFE5] bg-white px-2.5 py-1.5 text-[13px]" aria-label="Tanggal mulai">
                <span class="muted text-[13px]">s/d</span>
                <input type="date" name="sampai" value="{{ $sampai }}" class="rounded-lg border border-[#D9DFE5] bg-white px-2.5 py-1.5 text-[13px]" aria-label="Tanggal selesai">
                <select name="status" class="rounded-lg border border-[#D9DFE5] bg-white px-2.5 py-1.5 text-[13px]" aria-label="Filter status">
                    <option value="">Semua Status</option>
                    @foreach (['terkirim' => 'Terkirim', 'gagal' => 'Gagal', 'dilewati' => 'Dilewati'] as $nilai => $label)
                        <option value="{{ $nilai }}" @selected($status === $nilai)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="tahap" class="rounded-lg border border-[#D9DFE5] bg-white px-2.5 py-1.5 text-[13px]" aria-label="Filter langkah">
                    <option value="">Semua Langkah</option>
                    @foreach (\App\Models\BpjsPengiriman::TAHAP as $t)
                        <option value="{{ $t }}" @selected($tahap === $t)>{{ ucfirst($t) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn sm p"><i class="fa-solid fa-filter mr-1" aria-hidden="true"></i> Terapkan</button>
            </form>
        </div>

        <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            @foreach (\App\Models\BpjsPengiriman::TAHAP as $t)
                <a href="{{ route('bpjsmon.index', ['dari' => $dari, 'sampai' => $sampai, 'tahap' => $t]) }}" class="sheet flex flex-col gap-1 px-4 py-3.5 text-inherit no-underline transition hover:border-utama">
                    <div class="text-[13px] font-medium text-[#374151]">{{ ucfirst($t) }}</div>
                    <div class="text-[22px] font-bold tracking-tight text-utama">{{ number_format((int) ($ringkas[$t]['terkirim'] ?? 0), 0, ',', '.') }}</div>
                    <div class="text-[12px] text-[#B42318]">{{ ($ringkas[$t]['gagal'] ?? 0) > 0 ? ($ringkas[$t]['gagal'].' gagal') : '' }}&nbsp;</div>
                </a>
            @endforeach
        </section>

        <section class="sheet overflow-x-auto">
            <div class="flex items-center justify-between border-b border-[#E6EAEE] px-4 py-3">
                <div class="font-semibold">Log pengiriman <span class="muted font-normal">({{ $jumlahGagal }} gagal belum terselesaikan)</span></div>
                <span class="muted text-[12.5px]">Menampilkan {{ $daftar->total() }} entri</span>
            </div>
            <div class="min-w-[920px]">
                <div class="gr grid-cols-[150px_130px_170px_100px_minmax(0,1fr)_130px]">
                    <div class="gh">Waktu</div>
                    <div class="gh">Langkah</div>
                    <div class="gh">Pasien / Antrean</div>
                    <div class="gh">Status</div>
                    <div class="gh">Kode BPJS / Keterangan</div>
                    <div class="gh r">Aksi</div>
                </div>
                @forelse ($daftar as $row)
                    <div class="gr grid-cols-[150px_130px_170px_100px_minmax(0,1fr)_130px]">
                        <div class="gc text-[12.5px]">{{ $row->updated_at->timezone($zona)->format('d-m-Y H:i') }}</div>
                        <div class="gc font-medium">{{ ucfirst($row->tahap) }}@if ($row->sub_kunci) <span class="muted text-[11.5px]">{{ $row->sub_kunci }}</span>@endif</div>
                        <div class="gc text-[12.5px]">
                            <div><b>{{ $row->kunjungan?->no_antrean }}</b> · {{ $row->kunjungan?->poli?->nama }}</div>
                            <div class="muted truncate">{{ $row->kunjungan?->pasien?->nama ?? '-' }}</div>
                        </div>
                        <div class="gc"><span class="badge {{ ['terkirim' => 'b-g', 'gagal' => 'b-r', 'dilewati' => 'b-o'][$row->status] ?? 'b-n' }}">{{ ucfirst($row->status) }}</span></div>
                        <div class="gc text-[12.5px]">
                            @if ($row->kode_bpjs)<div class="font-mono text-[11.5px] text-[#0F766E]">{{ $row->kode_bpjs }}</div>@endif
                            @if ($row->pesan_galat)<div class="{{ $row->status === 'gagal' ? 'text-[#B42318]' : 'muted' }}">{{ $row->pesan_galat }}</div>@endif
                        </div>
                        <div class="gc act">
                            <form method="POST" action="{{ route('bpjsmon.kirim-kunjungan', $row->kunjungan_id) }}">
                                @csrf
                                <button type="submit" class="btn sm"><i class="fa-solid fa-paper-plane mr-1" aria-hidden="true"></i> Kirim</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <div class="px-4 py-8 text-center muted text-[13px]">Belum ada pengiriman pada rentang ini.</div>
                @endforelse
            </div>
            <div class="px-4 py-3">{{ $daftar->links() }}</div>
        </section>
    </main>
</x-layouts.pengaturan>
