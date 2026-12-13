<x-layouts.pengaturan title="Monitoring SatuSehat">
    <main class="flex min-w-0 flex-1 flex-col gap-[18px] px-6 py-5">
        <x-pesan />

        @unless ($aktif)
            <div class="alert o justify-between">
                <span>Integrasi SatuSehat saat ini berstatus <b>Nonaktif</b>. Aktifkan di Pengaturan SatuSehat untuk mengirim transaksi FHIR secara otomatis.</span>
                <a class="btn sm" href="{{ route('integrasi.edit', 'satusehat') }}">Buka Pengaturan</a>
            </div>
        @endunless

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <h1 class="m-0 text-base font-bold">Ringkasan transaksi FHIR</h1>
                <a href="{{ route('integrasi.edit', 'satusehat') }}" class="badge b-g no-underline">Pengaturan SatuSehat &rsaquo;</a>
            </div>
            <form method="GET" action="{{ route('satusehat.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="date" name="dari" value="{{ $dari }}" class="rounded-lg border border-[#D9DFE5] bg-white px-2.5 py-1.5 text-[13px]" aria-label="Tanggal mulai">
                <span class="muted text-[13px]">s/d</span>
                <input type="date" name="sampai" value="{{ $sampai }}" class="rounded-lg border border-[#D9DFE5] bg-white px-2.5 py-1.5 text-[13px]" aria-label="Tanggal selesai">
                <select name="status" class="rounded-lg border border-[#D9DFE5] bg-white px-2.5 py-1.5 text-[13px]" aria-label="Filter status">
                    <option value="">Semua Status</option>
                    @foreach (['terkirim' => 'Terkirim', 'gagal' => 'Gagal', 'dilewati' => 'Dilewati', 'menunggu' => 'Menunggu'] as $nilai => $label)
                        <option value="{{ $nilai }}" @selected($status === $nilai)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="resource" class="rounded-lg border border-[#D9DFE5] bg-white px-2.5 py-1.5 text-[13px]" aria-label="Filter resource">
                    <option value="">Semua Resource</option>
                    @foreach ($kartu as $k)
                        <option value="{{ $k['nama'] }}" @selected($resourceFilter === $k['nama'])>{{ $k['nama'] }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn sm p"><i class="fa-solid fa-filter mr-1" aria-hidden="true"></i> Terapkan</button>
            </form>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <form method="POST" action="{{ route('satusehat.location') }}">
                    @csrf
                    <button type="submit" class="btn sm">
                        <i class="fa-solid fa-location-dot mr-1" aria-hidden="true"></i> Sinkronkan Location ({{ $belumLokasi }} belum)
                    </button>
                </form>
                <form method="POST" action="{{ route('satusehat.kirim-ulang') }}">
                    @csrf
                    <button type="submit" class="btn sm" @disabled($jumlahGagal === 0)>
                        <i class="fa-solid fa-rotate-right mr-1" aria-hidden="true"></i> Kirim Ulang Gagal ({{ $jumlahGagal }})
                    </button>
                </form>
            </div>
            <div class="muted text-[12.5px]">
                Update data terakhir: <b>{{ $terakhir ? $terakhir->translatedFormat('d F Y, H:i') : 'Belum ada transaksi' }}</b>
            </div>
        </div>

        <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($kartu as $k)
                <a href="{{ route('satusehat.index', ['dari' => $dari, 'sampai' => $sampai, 'resource' => $k['nama']]) }}"
                    class="sheet flex flex-col justify-between gap-2 px-4 py-3.5 text-inherit no-underline transition hover:border-utama">
                    <div class="text-[13px] font-medium text-[#374151]">{{ $k['nama'] }}</div>
                    <div class="text-[24px] font-bold tracking-tight text-utama">
                        {{ $k['jumlah'] > 0 ? number_format($k['jumlah'], 0, ',', '.') : '-' }}
                    </div>
                </a>
            @endforeach
        </section>

        <section class="sheet overflow-x-auto">
            <div class="flex items-center justify-between border-b border-[#E6EAEE] px-4 py-3">
                <div class="font-semibold">Log Pengiriman Resource FHIR</div>
                <span class="muted text-[12.5px]">Menampilkan {{ $daftar->total() }} entri</span>
            </div>
            <div class="min-w-[920px]">
                <div class="gr grid-cols-[150px_140px_160px_110px_minmax(0,1fr)_130px]">
                    <div class="gh">Waktu</div>
                    <div class="gh">Resource</div>
                    <div class="gh">Pasien / Antrean</div>
                    <div class="gh">Status</div>
                    <div class="gh">ID SatuSehat / Keterangan</div>
                    <div class="gh r">Aksi</div>
                </div>
                @forelse ($daftar as $row)
                    @php
                        $badge = match ($row->status) {
                            'terkirim' => 'b-g',
                            'gagal' => 'b-r',
                            'dilewati' => 'b-o',
                            default => 'b-n',
                        };
                    @endphp
                    <div class="gr grid-cols-[150px_140px_160px_110px_minmax(0,1fr)_130px]">
                        <div class="gc text-[12.5px]">{{ $row->updated_at->timezone($zona)->format('d-m-Y H:i') }}</div>
                        <div class="gc font-medium">{{ $row->resource_type }}</div>
                        <div class="gc text-[12.5px]">
                            @if ($row->kunjungan)
                                <div><b>{{ $row->kunjungan->no_antrean }}</b></div>
                                <div class="muted truncate">{{ $row->kunjungan->pasien?->nama ?? '-' }}</div>
                            @else
                                <span class="muted">Master Data</span>
                            @endif
                        </div>
                        <div class="gc"><span class="badge {{ $badge }}">{{ ucfirst($row->status) }}</span></div>
                        <div class="gc text-[12.5px]">
                            @if ($row->satusehat_id)
                                <div class="font-mono text-[11.5px] text-[#0F766E]">{{ $row->satusehat_id }}</div>
                            @endif
                            @if ($row->pesan_galat)
                                <div class="text-[#B42318]">{{ $row->pesan_galat }}</div>
                            @endif
                        </div>
                        <div class="gc act">
                            @if ($row->kunjungan_id)
                                <form method="POST" action="{{ route('satusehat.kirim-kunjungan', $row->kunjungan_id) }}">
                                    @csrf
                                    <button type="submit" class="btn sm"><i class="fa-solid fa-paper-plane mr-1" aria-hidden="true"></i> Kirim</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="muted px-4 py-8 text-center text-[13.5px]">Belum ada riwayat pengiriman SatuSehat pada rentang tanggal ini.</div>
                @endforelse
            </div>
            @if ($daftar->hasPages())
                <div class="border-t border-[#E6EAEE] px-4 py-3">{{ $daftar->links() }}</div>
            @endif
        </section>
    </main>
</x-layouts.pengaturan>
