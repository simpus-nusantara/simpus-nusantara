@php
    $rute = route('lab.master');
    $ke = fn (array $ubah) => $rute.'?'.http_build_query(array_filter(array_merge(request()->query(), ['page' => null], $ubah), fn ($v) => $v !== null && $v !== ''));
    $katalog = $tab === 'katalog';
    $TH = 'border-r border-[#E1E5EA] px-3 py-2 font-semibold last:border-r-0';
    $TD = 'border-r border-[#E1E5EA] px-3 py-2 last:border-r-0';
    $pg = $daftar->currentPage();
    $akhir = $daftar->lastPage();
    $nomor = collect(range(1, $akhir))->filter(fn ($n) => $akhir <= 7 || $n === 1 || $n === $akhir || abs($n - $pg) <= 1)->values();
@endphp
<x-layouts.lab title="Master Tindakan Lab — Laboratorium">
    <div x-data="{
            pilih: [], detail: null, modal: @js((bool) old('_modal')),
            f: @js(['id' => old('_id'), 'kode' => old('kode', ''), 'nama' => old('nama', ''), 'kelompok' => old('kelompok', ''), 'spesimen' => old('spesimen', ''), 'tarif' => old('tarif', 0), 'manual' => ! old('_id') || (bool) old('_manual', 1)]),
            baru() { this.f = { id: null, kode: '', nama: '', kelompok: '', spesimen: '', tarif: 0, manual: true }; this.modal = true },
            ubah(b) { this.f = { ...b }; this.modal = true },
        }">
        <form class="cp" method="GET" action="{{ $rute }}">
            <span class="crumb">Laboratorium / <b>Master Tindakan Lab</b></span>
            <input type="hidden" name="tab" value="{{ $tab }}">
            @if ($arsip)<input type="hidden" name="arsip" value="1">@endif
            @unless ($katalog)
                <x-button variant="primary" @click="baru()"><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Manual</x-button>
            @endunless
            <select class="sel2" name="kelompok" aria-label="Filter kelompok" onchange="this.form.submit()">
                <option value="">Semua kelompok</option>
                @foreach ($kelompokList as $k)<option value="{{ $k }}" @selected($kelompok === $k)>{{ $k }}</option>@endforeach
            </select>
            <div class="search !order-4 !ml-auto !flex-[0_1_360px] !min-w-[240px]">
                <input class="sin" name="q" value="{{ $q }}" placeholder="Cari kode atau nama tindakan…" aria-label="Cari tindakan lab">
                <button type="submit" class="border-0 bg-transparent" aria-label="Cari"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>
            </div>
        </form>

        <nav class="tbar">
            <a @class(['tb', 'on' => ! $katalog]) href="{{ $ke(['tab' => 'digunakan', 'arsip' => null]) }}">Tindakan Digunakan<span class="n">{{ $jumlah['digunakan'] }}</span></a>
            <a @class(['tb', 'on' => $katalog]) href="{{ $ke(['tab' => 'katalog', 'arsip' => null]) }}">Katalog Nasional<span class="n">{{ $jumlah['katalog'] }}</span></a>
        </nav>

        @if ($katalog)
            <form class="flex flex-wrap items-center gap-3 border-b border-[#BFE0CB] bg-[#E3F3E9] px-6 py-2" method="POST" action="{{ route('lab.gunakan') }}" x-show="pilih.length" x-cloak>
                @csrf
                <template x-for="k in pilih" :key="k"><input type="hidden" name="kode[]" :value="k"></template>
                <b x-text="pilih.length + ' tindakan dipilih'"></b>
                <x-button type="submit" variant="primary" class="sm"><i class="fa-solid fa-check" aria-hidden="true"></i> Gunakan yang dipilih</x-button>
                <x-button class="sm" @click="pilih = []"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal pilih</x-button>
            </form>
        @endif

        <main class="flex flex-col gap-3 px-6 py-4">
            <x-pesan />
            @error('kode')<div class="alert r" role="alert">{{ $message }}</div>@enderror

            @if ($katalog && $kelompok !== '')
                <form method="POST" action="{{ route('lab.gunakan') }}" class="flex flex-wrap items-center gap-3">
                    @csrf
                    <input type="hidden" name="kelompok" value="{{ $kelompok }}">
                    <x-button type="submit" onclick="return confirm('Gunakan semua tindakan kelompok {{ $kelompok }}?')"><i class="fa-solid fa-layer-group" aria-hidden="true"></i> Gunakan semua kelompok {{ $kelompok }}</x-button>
                </form>
            @endif

            <div class="sheet overflow-x-auto">
                <table class="w-full min-w-[1100px] border-collapse text-[14px]">
                    <thead>
                        <tr class="border-y border-[#D9DFE5] bg-[#F8F9FA] text-left text-[13px] uppercase">
                            @if ($katalog)
                                <th class="{{ $TH }}" style="width:44px"><input type="checkbox" class="size-5" aria-label="Pilih semua di halaman ini"
                                    @change="pilih = $event.target.checked ? @js($daftar->pluck('kode')->diff($dipakai)->values()->all()) : []"></th>
                            @endif
                            <th class="{{ $TH }}" style="width:56px">No</th>
                            <th class="{{ $TH }}">Kode</th>
                            <th class="{{ $TH }}">Nama Tindakan</th>
                            <th class="{{ $TH }}">Kelompok</th>
                            <th class="{{ $TH }}">Spesimen</th>
                            @if ($katalog)
                                <th class="{{ $TH }}">Parameter</th>
                                <th class="{{ $TH }}">Satuan</th>
                                <th class="{{ $TH }}">Nilai Normal</th>
                                <th class="{{ $TH }}">Status</th>
                            @else
                                <th class="{{ $TH }} text-right">Tarif</th>
                                <th class="{{ $TH }}">Sumber</th>
                                <th class="{{ $TH }} w-[1%] whitespace-nowrap text-right">Aksi</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($daftar as $i => $b)
                            @php($no = $daftar->firstItem() + $i)
                            <tr class="border-t border-[#EDF0F2] align-top">
                                @if ($katalog)
                                    @php($sudah = in_array($b->kode, $dipakai, true))
                                    <td class="{{ $TD }}"><input type="checkbox" class="size-5" value="{{ $b->kode }}" x-model="pilih" @disabled($sudah) aria-label="Pilih {{ $b->nama }}"></td>
                                @endif
                                <td class="{{ $TD }}">{{ $no }}</td>
                                <td class="{{ $TD }}">{{ $b->kode }}</td>
                                <td class="{{ $TD }} font-bold">{{ $b->nama }}</td>
                                <td class="{{ $TD }}">{{ $b->kelompok }}</td>
                                <td class="{{ $TD }}">{{ $b->spesimen ?: '—' }}</td>
                                @if ($katalog)
                                    @php($param = $b->parameter)
                                    @php($tampil = $param->take(6))
                                    @php($sisa = $param->count() - $tampil->count())
                                    <td class="{{ $TD }}">
                                        @foreach ($tampil as $x)<div class="whitespace-nowrap leading-6">{{ $x->nama }}</div>@endforeach
                                        @if ($sisa > 0)<button type="button" class="lk leading-6" @click="detail = @js(['nama' => $b->nama, 'parameter' => $param->map(fn ($p) => ['nama' => $p->nama, 'satuan' => $p->satuan, 'rujukan' => $p->rujukan])->all()])">+{{ $sisa }} parameter lainnya</button>@endif
                                    </td>
                                    <td class="{{ $TD }}">
                                        @foreach ($tampil as $x)<div class="whitespace-nowrap leading-6">{{ $x->satuan ?: '—' }}</div>@endforeach
                                        @if ($sisa > 0)<div class="leading-6">&nbsp;</div>@endif
                                    </td>
                                    <td class="{{ $TD }}">
                                        @foreach ($tampil as $x)<div class="whitespace-nowrap leading-6">{{ $x->rujukan ?: '—' }}</div>@endforeach
                                        @if ($sisa > 0)<div class="leading-6">&nbsp;</div>@endif
                                    </td>
                                    <td class="{{ $TD }}">
                                        @if ($sudah)<span class="badge b-g">Sudah digunakan</span>@else<span class="muted">Belum</span>@endif
                                    </td>
                                @else
                                    <td class="{{ $TD }} text-right">Rp {{ number_format($b->tarif, 0, ',', '.') }}</td>
                                    <td class="{{ $TD }}"><span class="badge {{ $b->katalog_kode ? 'b-b' : 'b-o' }}">{{ $b->katalog_kode ? 'Katalog' : 'Manual' }}</span></td>
                                    <td class="{{ $TD }} w-[1%] whitespace-nowrap text-right">
                                        <div class="flex justify-end gap-1">
                                            <button type="button" class="btn sm" @click="ubah(@js(['id' => $b->id, 'kode' => $b->kode, 'nama' => $b->nama, 'kelompok' => $b->kelompok, 'spesimen' => (string) $b->spesimen, 'tarif' => $b->tarif, 'manual' => $b->katalog_kode === null]))"><i class="fa-solid fa-pen" aria-hidden="true"></i> Ubah</button>
                                            <form method="POST" action="{{ route('lab.arsip', $b->id) }}" onsubmit="return confirm('{{ $b->arsip ? 'Pulihkan' : 'Arsipkan' }} tindakan {{ e($b->nama) }}?')">
                                                @csrf
                                                <button type="submit" class="btn sm {{ $b->arsip ? '' : 'd' }}"><i class="fa-solid {{ $b->arsip ? 'fa-rotate-left' : 'fa-box-archive' }}" aria-hidden="true"></i> {{ $b->arsip ? 'Pulihkan' : 'Arsipkan' }}</button>
                                            </form>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr class="border-t border-[#EDF0F2]"><td colspan="{{ $katalog ? 10 : 9 }}" class="muted px-3 py-9 text-center">
                                @if ($katalog)Tidak ada tindakan di katalog yang cocok.@else Belum ada tindakan lab. Buka tab <b>Katalog Nasional</b> untuk memilih, atau klik <b>Tambah Manual</b>.@endif
                            </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="sheet flex flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-2.5">
                <label class="flex items-center gap-2 text-[13px]">
                    Tampilkan
                    <select class="sel2" aria-label="Jumlah data per halaman" onchange="location.href = this.value">
                        @foreach ([10, 25, 50, 100] as $n)<option value="{{ $ke(['ukuran' => $n]) }}" @selected($ukuran === $n)>{{ $n }}</option>@endforeach
                    </select>
                    data per halaman
                </label>
                <span class="muted text-[13px]">{{ $daftar->total() ? "Menampilkan {$daftar->firstItem()}–{$daftar->lastItem()} dari {$daftar->total()} data" : 'Tidak ada data' }}</span>
                <div class="flex flex-wrap items-center gap-1.5">
                    <a @class(['pg', 'off' => $pg === 1]) href="{{ $daftar->url(1) }}" aria-label="Halaman pertama">«</a>
                    <a @class(['pg', 'off' => $pg === 1]) href="{{ $daftar->url(max(1, $pg - 1)) }}">‹ Sebelumnya</a>
                    @foreach ($nomor as $i => $n)
                        @if ($i && $n - $nomor[$i - 1] > 1)<span class="pg gap">…</span>@endif
                        <a @class(['pg', 'on' => $n === $pg]) href="{{ $daftar->url($n) }}">{{ $n }}</a>
                    @endforeach
                    <a @class(['pg', 'off' => $pg === $akhir]) href="{{ $daftar->url(min($akhir, $pg + 1)) }}">Berikutnya ›</a>
                    <a @class(['pg', 'off' => $pg === $akhir]) href="{{ $daftar->url($akhir) }}" aria-label="Halaman terakhir">»</a>
                </div>
            </div>

            <div class="alert b"><span>
                @if ($katalog)
                    Centang tindakan yang dipakai puskesmas Anda, lalu klik <b>Gunakan yang dipilih</b>. Katalog disiapkan oleh tim pusat; nilai rujukan adalah acuan umum dan perlu diverifikasi tenaga laboratorium.
                @else
                    Tarif diisi oleh puskesmas. Tindakan yang diarsipkan tidak muncul lagi sebagai pilihan order lab.
                    <a class="lk" href="{{ $ke(['arsip' => $arsip ? null : 1]) }}">{{ $arsip ? 'Tampilkan yang aktif' : 'Tampilkan arsip' }}</a>
                @endif
            </span></div>
        </main>

        {{-- Modal tambah manual / ubah tarif --}}
        <div class="ov !fixed z-40 overflow-y-auto" x-show="modal" x-cloak @keydown.escape.window="modal = false">
            <div class="mod" role="dialog" aria-modal="true" aria-label="Tindakan lab">
                <div class="mh"><span x-text="f.id ? 'Ubah Tindakan Lab' : 'Tambah Tindakan Lab Manual'"></span><x-button class="sm" @click="modal = false" aria-label="Tutup">&times;</x-button></div>
                <form method="POST" :action="f.id ? @js(url('lab/tindakan')).concat('/', f.id) : @js(route('lab.store'))">
                    @csrf
                    <input type="hidden" name="_method" value="PUT" :disabled="!f.id">
                    <input type="hidden" name="_modal" value="1">
                    <input type="hidden" name="_id" :value="f.id" :disabled="!f.id">
                    <input type="hidden" name="_manual" :value="f.manual ? 1 : 0">
                    <div class="mb">
                        @if ($errors->any())<div class="alert r fw" role="alert"><span>{{ $errors->first() }}</span></div>@endif
                        <label class="fw"><div class="lbl">Kode</div><input class="inp" name="kode" x-model="f.kode" maxlength="20" :readonly="!f.manual" :disabled="!f.manual" placeholder="mis. MNL-001" required></label>
                        <label class="fw"><div class="lbl">Nama Tindakan</div><input class="inp" name="nama" x-model="f.nama" maxlength="120" placeholder="mis. Tes Khusus" required></label>
                        <label class="fw"><div class="lbl">Kelompok</div>
                            <input class="inp" name="kelompok" x-model="f.kelompok" maxlength="40" list="daftar-kelompok" placeholder="mis. Hematologi" required>
                            <datalist id="daftar-kelompok">@foreach ($kelompokList as $k)<option value="{{ $k }}">@endforeach</datalist>
                        </label>
                        <label class="fw"><div class="lbl">Spesimen</div><input class="inp" name="spesimen" x-model="f.spesimen" maxlength="40" placeholder="mis. Darah EDTA"></label>
                        <label class="fw"><div class="lbl">Tarif (Rp)</div><input class="inp !max-w-[220px]" type="number" name="tarif" x-model="f.tarif" min="0" required></label>
                    </div>
                    <div class="mf">
                        <x-button type="submit" variant="primary">Simpan</x-button>
                        <x-button @click="modal = false">Batal</x-button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal parameter katalog --}}
        <div class="ov !fixed z-40 overflow-y-auto" x-show="detail" x-cloak @keydown.escape.window="detail = null">
            <div class="mod" role="dialog" aria-modal="true" aria-label="Parameter tindakan">
                <div class="mh"><span x-text="'Parameter: ' + detail?.nama"></span><x-button class="sm" @click="detail = null" aria-label="Tutup">&times;</x-button></div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-[14px]">
                        <thead><tr class="border-y border-[#D9DFE5] bg-[#F8F9FA] text-left text-[13px] uppercase"><th class="{{ $TH }}" style="width:56px">No</th><th class="{{ $TH }}">Parameter</th><th class="{{ $TH }}">Satuan</th><th class="{{ $TH }}">Nilai Rujukan</th></tr></thead>
                        <tbody>
                            <template x-for="(p, i) in detail?.parameter ?? []" :key="i">
                                <tr class="border-t border-[#EDF0F2]">
                                    <td class="{{ $TD }}" x-text="i + 1"></td>
                                    <td class="{{ $TD }} font-bold" x-text="p.nama"></td>
                                    <td class="{{ $TD }}" x-text="p.satuan || '—'"></td>
                                    <td class="{{ $TD }}" x-text="p.rujukan || '—'"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <div class="mf"><x-button @click="detail = null">Tutup</x-button></div>
            </div>
        </div>
    </div>
</x-layouts.lab>
