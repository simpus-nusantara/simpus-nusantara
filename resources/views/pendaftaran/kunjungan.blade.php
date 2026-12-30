@php
    $judul = $antrean ? 'Antrean Poli' : 'Pendaftaran & Kunjungan';
    $aksiRute = $antrean ? 'antrean' : 'kunjungan';
    $bolehDaftar = auth()->user()->peran->boleh(\App\Enums\Modul::Pendaftaran);
    $bolehAsesmen = auth()->user()->peran->boleh(\App\Enums\Modul::Antrean);
    $bolehPeriksa = auth()->user()->peran->boleh(\App\Enums\Modul::Pemeriksaan);
    // Kelas ditulis utuh agar ikut terbaca saat build Tailwind (tidak boleh disambung dari potongan teks).
    $grid = $tampilPulang
        ? 'grid-cols-[150px_140px_minmax(0,1.4fr)_110px_100px_minmax(0,1fr)_minmax(0,1fr)_90px_130px_240px]'
        : 'grid-cols-[150px_140px_minmax(0,1.4fr)_110px_100px_minmax(0,1fr)_minmax(0,1fr)_90px_240px]';
    $warnaPulang = ['Berobat Jalan' => 'b-g', 'Rujuk Vertikal' => 'b-b', 'Rujuk Horizontal' => 'b-b', 'Rujuk Atas Permintaan (APS)' => 'b-o', 'Meninggal' => 'b-r'];
@endphp
<x-layouts.app :title="$antrean ? 'Antrean Poli — Daftar Kunjungan' : 'Pendaftaran & Kunjungan — Kunjungan Hari Ini'">
    @if ($antrean)
        <x-nav judul="Antrean Poli">
            <a class="m on" href="{{ route('modul.antrean') }}">Papan Kunjungan</a>
            @if ($bolehDaftar)
                <a class="m" href="{{ route('modul.pendaftaran') }}">Semua Kunjungan</a>
            @endif
            @if (auth()->user()->peran->boleh(\App\Enums\Modul::Konfigurasi))
                <a class="m" href="{{ route('master.poli.index') }}">Konfigurasi Poli</a>
            @endif
        </x-nav>
    @else
        <x-nav judul="Pendaftaran & Kunjungan">
            <a class="m" href="{{ route('pasien.index') }}"><i class="fa-solid fa-users" aria-hidden="true"></i>Database Pasien</a>
            <a class="m" href="{{ route('pasien.create') }}"><i class="fa-solid fa-user-plus" aria-hidden="true"></i>Pendaftaran Pasien Baru</a>
            <a class="m" href="{{ route('kunjungan.daftar') }}"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>Pendaftaran Kunjungan</a>
            <a class="m on" href="{{ route('modul.pendaftaran') }}"><i class="fa-solid fa-calendar-day" aria-hidden="true"></i>Kunjungan Hari Ini</a>
        </x-nav>
    @endif
    <div x-data="kunjunganDaftar(@js(auth()->user()->puskesmas->suaraDiPetugas()))">
        <form method="GET" action="{{ route($rute) }}">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="cp">
                <span class="crumb">{{ $judul }} / <b>{{ $antrean ? 'Daftar Kunjungan' : 'Kunjungan Hari Ini' }}</b></span>
                @if ($bolehDaftar)
                    <a class="btn p" href="{{ route('kunjungan.daftar') }}">+ Daftarkan Kunjungan</a>
                @endif
                <span class="muted ml-auto">{{ $daftar->total() ? $daftar->firstItem().'–'.$daftar->lastItem().' / '.$daftar->total() : '0 data' }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-x-6 gap-y-3 border-b border-[#D9DFE5] bg-white px-6 py-3">
                <input class="inp !w-[220px]" name="nama" value="{{ $nama }}" placeholder="Cari nama pasien…" aria-label="Cari nama pasien" onchange="this.form.submit()">
                <div class="flex items-center gap-2">
                    <span class="muted text-[13px] font-semibold">Periode</span>
                    <input class="inp !w-[150px]" type="date" name="dari" value="{{ $dari }}" aria-label="Tanggal awal" onchange="this.form.submit()">
                    <span class="muted">s/d</span>
                    <input class="inp !w-[150px]" type="date" name="sampai" value="{{ $sampai }}" aria-label="Tanggal akhir" onchange="this.form.submit()">
                </div>
                @foreach (['jaminan' => ['Penjamin', ['BPJS' => 'BPJS', 'Umum' => 'Umum']], 'poli' => ['Poli', $poli], 'dokter' => ['Dokter', $dokter]] as $n => [$label, $opsi])
                    <label class="flex items-center gap-2">
                        <span class="muted text-[13px] font-semibold">{{ $label }}</span>
                        <select @class(['inp !w-auto max-w-[200px]' => $n === 'jaminan', 'w-[180px]' => $n !== 'jaminan']) name="{{ $n }}" @if ($n === 'jaminan') onchange="this.form.submit()" @else x-data="pilihCari" data-kirim @endif>
                            <option value="">Semua</option>
                            @foreach ($opsi as $nilai => $teks)
                                <option value="{{ $nilai }}" @selected(request($n) === (string) $nilai)>{{ $teks }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
                @if (request()->hasAny(['nama', 'jaminan', 'poli', 'dokter', 'dari']))
                    <a class="btn sm" href="{{ route($rute, ['tab' => $tab]) }}">Reset Filter</a>
                @endif
            </div>
        </form>
        <nav class="tbar">
            @foreach ($tabs as $i => $t)
                <a @class(['tb', 'up', 'on' => $tab === $i]) href="{{ request()->fullUrlWithQuery(['tab' => $i, 'page' => 1]) }}">{{ $t['label'] }}<span class="n">{{ $t['jumlah'] }}</span></a>
            @endforeach
        </nav>
        <main class="flex flex-col gap-3 px-6 py-4">
            <div class="sheet overflow-x-auto">
                <div class="{{ $tampilPulang ? 'min-w-[1380px]' : 'min-w-[1250px]' }}">
                    <div class="gr {{ $grid }}">
                        <div class="gh"><span class="hs">No. Registrasi</span></div>
                        <x-kolom-urut kunci="no" :urut="$urut" :arah="$arah">No. Antrean</x-kolom-urut>
                        <div class="gh"><span class="hs">Pasien</span></div>
                        <div class="gh"><span class="hs">No. RM</span></div>
                        <x-kolom-urut kunci="tanggal" :urut="$urut" :arah="$arah">Tanggal</x-kolom-urut>
                        <div class="gh"><span class="hs">Poli</span></div>
                        <div class="gh"><span class="hs">Dokter</span></div>
                        <x-kolom-urut kunci="jaminan" :urut="$urut" :arah="$arah">Penjamin</x-kolom-urut>
                        @if ($tampilPulang)
                            <div class="gh"><span class="hs">Status Pulang</span></div>
                        @endif
                        <div class="gh r">Aksi</div>
                    </div>
                    @forelse ($daftar as $k)
                        <div class="gr {{ $grid }}">
                            <div class="gc nw">{{ $k->registrasi->no_registrasi }}</div>
                            <div class="gc nw gap-2">
                                <b>{{ $k->no_antrean }}</b>
                                @php
                                    $bisaPanggil = match ($k->tahap) {
                                        \App\Enums\TahapKunjungan::Farmasi => auth()->user()->peran->boleh(\App\Enums\Modul::Farmasi),
                                        \App\Enums\TahapKunjungan::Kasir => auth()->user()->peran->boleh(\App\Enums\Modul::Kasir),
                                        \App\Enums\TahapKunjungan::Terdaftar, \App\Enums\TahapKunjungan::Asesmen, \App\Enums\TahapKunjungan::Menunggu, \App\Enums\TahapKunjungan::Dipanggil, \App\Enums\TahapKunjungan::Diperiksa => $bolehAsesmen || $bolehDaftar,
                                        default => false,
                                    };
                                    $tujuanPanggil = in_array($k->tahap, [\App\Enums\TahapKunjungan::Farmasi, \App\Enums\TahapKunjungan::Kasir], true) ? ucfirst($k->tahap->value) : $k->poli->nama;
                                @endphp
                                @if ($bisaPanggil)
                                    <button type="button" class="inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-full border border-[#D9DFE5] bg-white text-[#15803D] transition-colors hover:border-[#15803D] hover:bg-[#EAF5EE]"
                                            :class="memanggil === '{{ $k->id }}' ? '!border-[#15803D] !bg-[#15803D] !text-white' : ''"
                                            @click="panggil('{{ $k->id }}', '{{ route($aksiRute.'.panggil', $k->id) }}', @js($k->no_antrean), @js($tujuanPanggil), @js($k->pasien->nama))"
                                            title="Panggil antrean {{ $k->no_antrean }}" aria-label="Panggil antrean {{ $k->no_antrean }}">
                                        <i class="fa-solid fa-volume-high text-[13px]" :class="memanggil === '{{ $k->id }}' ? 'fa-beat-fade' : ''" aria-hidden="true"></i>
                                    </button>
                                @endif
                            </div>
                            <div class="gc flex-wrap gap-2">
                                {{ $k->pasien->nama }}
                                @if ($antrean && $k->pasien->alergi)
                                    <span class="badge b-r">Alergi: {{ $k->pasien->alergi }}</span>
                                @endif
                            </div>
                            <div class="gc nw">{{ $k->pasien->no_rm }}</div>
                            <div class="gc nw">{{ $k->tanggal->format('d-m-Y') }}</div>
                            <div class="gc">{{ $k->poli->nama }}</div>
                            <div class="gc">{{ $k->nakes?->nama ?? '—' }}</div>
                            <div class="gc"><span class="badge {{ $k->jaminan === 'BPJS' ? 'b-b' : 'b-g' }}">{{ $k->jaminan }}</span></div>
                            @php
                                $peran = auth()->user()->peran;
                                // Tiap aksi: satu entri. Aksi "utama" pertama tampil sebagai tombol; sisanya masuk menu titik tiga.
                                $aksi = [];
                                $perawat = $peran === \App\Enums\Peran::Perawat;
                                $farmasi = $peran === \App\Enums\Peran::Apotek;
                                $kasir = $peran === \App\Enums\Peran::Kasir;
                                if ($bolehAsesmen && $k->tahap === \App\Enums\TahapKunjungan::Asesmen) {
                                    $aksi[] = ['jenis' => 'link', 'utama' => true, 'p' => true, 'label' => 'Isi Asesmen', 'ikon' => 'fa-clipboard-list', 'href' => route('asesmen.edit', $k->id)];
                                }
                                if ($bolehAsesmen && $k->tahap === \App\Enums\TahapKunjungan::Terdaftar) {
                                    $aksi[] = ['jenis' => 'form', 'utama' => true, 'p' => true, 'label' => 'Isi Asesmen', 'ikon' => 'fa-clipboard-list', 'url' => route('antrean.tahap', $k->id), 'isi' => ['tahap' => 'asesmen', 'isi' => 1]];
                                }
                                if ($k->lab_permintaan && $peran->boleh(\App\Enums\Modul::Lab) && in_array($k->tahap, [\App\Enums\TahapKunjungan::Menunggu, \App\Enums\TahapKunjungan::Dipanggil, \App\Enums\TahapKunjungan::Diperiksa, \App\Enums\TahapKunjungan::Selesai], true)) {
                                    $aksi[] = ['jenis' => 'link', 'utama' => true, 'p' => true, 'label' => $k->tahap === \App\Enums\TahapKunjungan::Selesai ? 'Lihat Hasil Lab' : 'Isi Hasil Lab', 'ikon' => 'fa-vial-circle-check', 'href' => route('lab.hasil', $k->id)];
                                }
                                if (! $k->lab_permintaan && $bolehPeriksa && ! $perawat && ($k->pemeriksaan || in_array($k->tahap, [\App\Enums\TahapKunjungan::Menunggu, \App\Enums\TahapKunjungan::Dipanggil, \App\Enums\TahapKunjungan::Diperiksa], true))) {
                                    // Pemeriksaan yang sudah diselesaikan terkunci: hanya bisa dilihat.
                                    $label = ! $k->pemeriksaan ? 'Input Pemeriksaan' : ($k->pemeriksaan->terkunci ? 'Lihat Pemeriksaan' : 'Edit Pemeriksaan');
                                    $aksi[] = ['jenis' => 'link', 'utama' => true, 'p' => true, 'label' => $label, 'ikon' => 'fa-stethoscope', 'href' => route('pemeriksaan.edit', $k->id)];
                                }
                                if ($k->tahap === \App\Enums\TahapKunjungan::Kasir && ! $k->lab_permintaan && $k->pemeriksaan && $peran->boleh(\App\Enums\Modul::Kasir)) {
                                    $rincian = $k->pemeriksaan->rincianTagihan();
                                    $aksi[] = ['jenis' => 'klik', 'utama' => true, 'p' => true, 'label' => 'Input Pembayaran', 'ikon' => 'fa-cash-register', 'klik' => "metode = 'Tunai'; diterima = ''; bayar = ".\Illuminate\Support\Js::from([
                                        'judul' => 'Pembayaran · '.$k->no_antrean.' · '.$k->pasien->nama, 'rm' => $k->pasien->no_rm, 'poli' => $k->poli->nama, 'dokter' => $k->nakes?->nama ?? '—',
                                        'rincian' => $rincian, 'total' => (int) array_sum(array_column($rincian, 'subtotal')), 'url' => route('kasir.bayar', $k->id),
                                    ])];
                                }
                                if ($k->pembayaran && $peran->boleh(\App\Enums\Modul::Kasir)) {
                                    $aksi[] = ['jenis' => 'link', 'utama' => true, 'label' => 'Cetak Kwitansi', 'ikon' => 'fa-print', 'href' => route('kasir.kwitansi', $k->pembayaran->id), 'baru' => true];
                                }
                                if (! $k->lab_permintaan && $k->pemeriksaan && count($k->pemeriksaan->resep ?? []) && ! $kasir && ($farmasi || $k->tahap !== \App\Enums\TahapKunjungan::Kasir)) {
                                    $proses = $farmasi && $k->tahap === \App\Enums\TahapKunjungan::Farmasi;
                                    $aksi[] = ['jenis' => 'klik', 'utama' => $farmasi, 'p' => $proses, 'label' => $proses ? 'Proses Resep' : 'Lihat Resep', 'ikon' => 'fa-prescription-bottle-medical', 'klik' => 'resep = '.\Illuminate\Support\Js::from([
                                        'judul' => 'Resep · '.$k->no_antrean.' · '.$k->pasien->nama, 'dokter' => $k->nakes?->nama ?? '—', 'alergi' => (string) $k->pasien->alergi,
                                        'diserahkan' => $k->pemeriksaan->obat_diserahkan_at?->format('d-m-Y H:i'),
                                        'item' => collect($k->pemeriksaan->resep)->map(fn ($r) => ['nama' => $r['nama'] ?? '—', 'qty' => $r['qty'] ?? '', 'aturan' => $r['aturan'] ?? ''])->values()->all(),
                                        'serah' => $peran->boleh(\App\Enums\Modul::Farmasi) && $k->tahap === \App\Enums\TahapKunjungan::Farmasi && ! $k->pemeriksaan->obat_diserahkan_at ? route('farmasi.resep.serah', $k->pemeriksaan->id) : null,
                                        'url' => $peran->boleh(\App\Enums\Modul::Farmasi) && $k->tahap === \App\Enums\TahapKunjungan::Farmasi ? route('farmasi.resep', ['id' => $k->pemeriksaan->id]) : null,
                                    ])];
                                }
                                foreach ($k->lab_permintaan || ! $bolehAsesmen ? [] : $k->tahap->tombol() as [$tujuan, $label, $kelas]) {
                                    if ($tujuan === \App\Enums\TahapKunjungan::Menunggu && $k->tahap === \App\Enums\TahapKunjungan::Asesmen) {
                                        continue;
                                    }
                                    $aksi[] = ['jenis' => 'form', 'utama' => $kelas === 'p', 'p' => $kelas === 'p', 'bahaya' => $kelas === 'd', 'label' => $label, 'url' => route($aksiRute.'.tahap', $k->id), 'isi' => ['tahap' => $tujuan->value]];
                                }
                                if ($bolehAsesmen || $bolehDaftar) $aksi[] = ['jenis' => 'klik', 'label' => 'Detail', 'ikon' => 'fa-circle-info', 'klik' => 'ubah = '.\Illuminate\Support\Js::from([
                                    'url' => route($aksiRute.'.update', $k->id), 'tahapUrl' => route($aksiRute.'.tahap', $k->id), 'judul' => $k->no_antrean.' · '.$k->pasien->nama,
                                    'status' => $k->tahap->label(), 'nakes_id' => (string) $k->getAttribute('nakes_id'), 'keluhan' => (string) $k->keluhan, 'batal' => $k->tahap->bolehKe(\App\Enums\TahapKunjungan::Batal),
                                ])];
                                if ($bolehPeriksa && $tampilPulang && in_array($k->pemeriksaan?->status_pulang, ['Rujuk Vertikal', 'Rujuk Horizontal'], true)) {
                                    $aksi[] = ['jenis' => 'link', 'label' => 'Cetak Surat Rujukan', 'ikon' => 'fa-print', 'href' => route('pemeriksaan.surat-rujukan', $k->id), 'baru' => true];
                                }
                                // Tombol yang tampil: aksi utama pertama, atau aksi pertama bila tidak ada; sisanya di menu.
                                $kunci = collect($aksi)->search(fn ($a) => ! empty($a['utama']));
                                $kunci = $kunci === false ? 0 : $kunci;
                                $tampil = $aksi[$kunci] ?? null;
                                $sisa = array_values(array_filter($aksi, fn ($a, $n) => $n !== $kunci, ARRAY_FILTER_USE_BOTH));
                            @endphp
                            @if ($tampilPulang)
                                @php($pulang = $k->pemeriksaan?->status_pulang)
                                <div class="gc">
                                    @if ($pulang)
                                        <div class="flex flex-col items-start gap-1">
                                            <span class="badge {{ $warnaPulang[$pulang] ?? 'b-n' }} !whitespace-normal !leading-tight">{{ $pulang }}</span>
                                        </div>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </div>
                            @endif
                            <div class="gc act">
                                @if ($tampil)
                                    @include('pendaftaran._aksi', ['a' => $tampil, 'menu' => false])
                                @endif
                                @if ($sisa)
                                    <div class="relative" x-data="{ b: false, atur() { const r = this.$refs.t.getBoundingClientRect(); const m = this.$refs.m; m.style.left = 'auto'; m.style.right = Math.max(8, window.innerWidth - r.right) + 'px'; const naik = r.bottom + 4 + m.offsetHeight > window.innerHeight - 8 && r.top - 4 - m.offsetHeight > 8; m.style.top = naik ? (r.top - 4 - m.offsetHeight) + 'px' : (r.bottom + 4) + 'px' } }" @click.outside="b = false" @keydown.escape.window="b = false" @scroll.window="b = false" @resize.window="b = false">
                                        <button type="button" class="btn sm" x-ref="t" @click="b = !b; $nextTick(() => atur())" :aria-expanded="b" aria-haspopup="menu" aria-label="Aksi lainnya"><i class="fa-solid fa-ellipsis-vertical" aria-hidden="true"></i></button>
                                        <div x-ref="m" x-show="b" x-cloak role="menu" @click="b = false" class="fixed z-50 min-w-[210px] overflow-hidden rounded-lg border border-[#E1E5EA] bg-white py-1.5 shadow-[0_8px_24px_rgba(31,41,51,.16)]">
                                            @foreach ($sisa as $a)
                                                @include('pendaftaran._aksi', ['a' => $a, 'menu' => true])
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="muted p-9 text-center">Tidak ada data.</div>
                    @endforelse
                </div>
            </div>
            <x-paginasi :daftar="$daftar" :ukuran="$ukuran" />
        </main>

        <div class="ov !fixed z-40" x-show="ubah" x-cloak @keydown.escape.window="ubah = null">
            <div class="mod" role="dialog" aria-modal="true">
                <div class="mh"><span x-text="ubah?.judul"></span><x-button class="sm" @click="ubah = null" aria-label="Tutup">&times;</x-button></div>
                <form method="POST" :action="ubah?.url">
                    @csrf
                    @method('PUT')
                    <div class="mb">
                        <div class="fw muted">Status: <b x-text="ubah?.status"></b></div>
                        <label class="fw">
                            <div class="lbl">Dokter</div>
                            <select class="inp" name="nakes_id" :value="ubah?.nakes_id" x-effect="$el.value = ubah?.nakes_id ?? ''">
                                <option value="">— Tidak ditentukan —</option>
                                @foreach ($dokter as $id => $teks)
                                    <option value="{{ $id }}">{{ $teks }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="fw">
                            <div class="lbl">Keluhan Singkat</div>
                            <input class="inp" name="keluhan" :value="ubah?.keluhan" placeholder="keluhan utama">
                        </label>
                    </div>
                    <div class="mf">
                        <x-button type="submit" variant="primary">Simpan &amp; Tutup</x-button>
                        <x-button @click="ubah = null">Tutup</x-button>
                        <x-button type="submit" variant="danger" class="ml-auto" form="batal-kunjungan" x-show="ubah?.batal">Batalkan Kunjungan</x-button>
                    </div>
                </form>
                <form id="batal-kunjungan" method="POST" :action="ubah?.tahapUrl" onsubmit="return confirm('Batalkan kunjungan ini?')">
                    @csrf
                    <input type="hidden" name="tahap" value="batal">
                </form>
            </div>
        </div>
        <div class="ov !fixed z-40" x-show="bayar" x-cloak @keydown.escape.window="bayar = null">
            <div class="mod !max-w-[760px]" role="dialog" aria-modal="true" aria-label="Pembayaran">
                <div class="mh"><span x-text="bayar?.judul"></span><x-button class="sm" @click="bayar = null" aria-label="Tutup">&times;</x-button></div>
                <form method="POST" :action="bayar?.url">
                    @csrf
                    <div class="mb">
                        <div class="fw muted"><span x-text="`No. RM ${bayar?.rm} · ${bayar?.poli} · ${bayar?.dokter}`"></span></div>
                        <div class="fw overflow-x-auto">
                            <table class="w-full border-collapse text-[14px]">
                                <thead><tr class="border-y border-[#D9DFE5] bg-[#F8F9FA] text-left text-[13px] uppercase"><th class="border-r border-[#E1E5EA] px-3 py-2 font-semibold" style="width:48px">No</th><th class="border-r border-[#E1E5EA] px-3 py-2 font-semibold">Rincian</th><th class="border-r border-[#E1E5EA] px-3 py-2 font-semibold">Jenis</th><th class="border-r border-[#E1E5EA] px-3 py-2 text-right font-semibold" style="width:60px">Jml</th><th class="border-r border-[#E1E5EA] px-3 py-2 text-right font-semibold">Tarif</th><th class="px-3 py-2 text-right font-semibold">Subtotal</th></tr></thead>
                                <tbody>
                                    <template x-for="(b, i) in bayar?.rincian ?? []" :key="i">
                                        <tr class="border-t border-[#EDF0F2]"><td class="border-r border-[#E1E5EA] px-3 py-2" x-text="i + 1"></td><td class="border-r border-[#E1E5EA] px-3 py-2 font-bold" x-text="b.nama"></td><td class="border-r border-[#E1E5EA] px-3 py-2" x-text="b.jenis"></td><td class="border-r border-[#E1E5EA] px-3 py-2 text-right" x-text="b.qty"></td><td class="border-r border-[#E1E5EA] px-3 py-2 text-right" x-text="b.tarif.toLocaleString('id-ID')"></td><td class="px-3 py-2 text-right" x-text="b.subtotal.toLocaleString('id-ID')"></td></tr>
                                    </template>
                                </tbody>
                                <tfoot><tr class="border-t-2 border-[#D9DFE5] bg-[#F8F9FA] font-bold"><td colspan="5" class="px-3 py-2 text-right uppercase">Total Tagihan</td><td class="px-3 py-2 text-right" x-text="'Rp ' + (bayar?.total ?? 0).toLocaleString('id-ID')"></td></tr></tfoot>
                            </table>
                        </div>
                        <div class="fw">
                            <div class="lbl">Cara Bayar</div>
                            <div class="flex flex-wrap gap-2">
                                @foreach (\App\Models\Pembayaran::METODE as $m)
                                    <label class="flex cursor-pointer items-center gap-2 rounded-md border border-[#D9DFE5] px-3 py-2" :class="metode === @js($m) ? 'border-[#15803D] bg-[#F7F1F5] font-bold' : ''">
                                        <input type="radio" name="metode" value="{{ $m }}" x-model="metode"> {{ $m }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                        <label class="fw" x-show="metode === 'Tunai'">
                            <div class="lbl">Uang Diterima (Rp)</div>
                            <input class="inp !max-w-[240px]" type="number" name="dibayar" min="0" step="1" x-model="diterima" :required="metode === 'Tunai'" :disabled="metode !== 'Tunai'" inputmode="numeric">
                            <div class="mt-1 text-[13px]" x-show="diterima !== ''">
                                <span x-show="Number(diterima) >= (bayar?.total ?? 0)">Kembalian: <b x-text="'Rp ' + (Number(diterima) - (bayar?.total ?? 0)).toLocaleString('id-ID')"></b></span>
                                <span class="text-[#B42318]" x-show="Number(diterima) < (bayar?.total ?? 0)">Uang diterima kurang dari total tagihan.</span>
                            </div>
                        </label>
                        <div class="fw muted" x-show="metode !== 'Tunai'">Dibayar pas sesuai total tagihan.</div>
                    </div>
                    <div class="mf">
                        <x-button type="submit" variant="primary"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Bayar &amp; Cetak Kwitansi</x-button>
                        <x-button @click="bayar = null">Batal</x-button>
                    </div>
                </form>
            </div>
        </div>
        <div class="ov !fixed z-40" x-show="resep" x-cloak @keydown.escape.window="resep = null">
            <div class="mod !max-w-[720px]" role="dialog" aria-modal="true" aria-label="Resep">
                <div class="mh"><span x-text="resep?.judul"></span><x-button class="sm" @click="resep = null" aria-label="Tutup">&times;</x-button></div>
                <div class="mb">
                    <div class="fw muted">Dokter: <b x-text="resep?.dokter"></b></div>
                    <div class="alert r fw" x-show="resep?.alergi" role="alert"><span>Alergi pasien: <b x-text="resep?.alergi"></b></span></div>
                    <div class="fw overflow-x-auto">
                        <table class="w-full border-collapse text-[14px]">
                            <thead><tr class="border-y border-[#D9DFE5] bg-[#F8F9FA] text-left text-[13px] uppercase"><th class="border-r border-[#E1E5EA] px-3 py-2 font-semibold" style="width:56px">No</th><th class="border-r border-[#E1E5EA] px-3 py-2 font-semibold">Nama Obat</th><th class="border-r border-[#E1E5EA] px-3 py-2 font-semibold" style="width:90px">Jumlah</th><th class="px-3 py-2 font-semibold">Aturan Pakai</th></tr></thead>
                            <tbody>
                                <template x-for="(r, i) in resep?.item ?? []" :key="i">
                                    <tr class="border-t border-[#EDF0F2]"><td class="border-r border-[#E1E5EA] px-3 py-2" x-text="i + 1"></td><td class="border-r border-[#E1E5EA] px-3 py-2 font-bold" x-text="r.nama"></td><td class="border-r border-[#E1E5EA] px-3 py-2" x-text="r.qty"></td><td class="px-3 py-2" x-text="r.aturan"></td></tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <div class="fw"><span class="badge b-g" x-show="resep?.diserahkan"><i class="fa-solid fa-check" aria-hidden="true"></i> Selesai diproses · <span x-text="resep?.diserahkan"></span></span></div>
                </div>
                <div class="mf">
                    <form method="POST" :action="resep?.serah" x-show="resep?.serah" x-data="{ sibuk: false }" @submit="sibuk = true" onsubmit="return confirm('Tandai resep ini selesai diproses? Obat dianggap sudah diserahkan dan stok gudang dipotong.')">
                        @csrf
                        <button type="submit" class="btn p" :disabled="sibuk"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Tandai Selesai Diproses</button>
                    </form>
                    <a class="btn" x-show="resep?.url" :href="resep?.url"><i class="fa-solid fa-pills" aria-hidden="true"></i> Buka di Farmasi</a>
                    <x-button @click="resep = null">Tutup</x-button>
                </div>
            </div>
        </div>
        <x-notifikasi />
    </div>
</x-layouts.app>
