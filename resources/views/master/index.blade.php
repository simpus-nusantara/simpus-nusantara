@php
    $referensi ??= '';
    $index = route("master.$slug.index");
    $saring = request()->query();
    $ke = fn (array $ubah) => $index.'?'.http_build_query(array_filter(array_merge($saring, ['page' => null], $ubah), fn ($v) => $v !== null && $v !== ''));
    $kosong = collect($kolom)->map(fn ($k) => (string) ($k['def'] ?? ''))->all();
    $buka = old('_modal', session('lagi') ? 'baru' : null);
    $pg = $daftar->currentPage();
    $akhir = $daftar->lastPage();
    $nomor = collect(range(1, $akhir))->filter(fn ($n) => $akhir <= 7 || $n === 1 || $n === $akhir || abs($n - $pg) <= 1)->values();
@endphp
<x-dynamic-component :component="in_array($slug, ['obat', 'gudang'], true) ? 'layouts.farmasi' : 'layouts.konfigurasi'" :title="'Master '.$entitas">
    <div x-data="daftar(@js(['baris' => $baris, 'kosong' => $kosong, 'url' => $index, 'buka' => $buka, 'vals' => collect(old())->only(array_keys(array_filter($kolom, fn ($k) => ($k['type'] ?? '') !== 'password')))->map(fn ($v) => (string) $v)->all()]))">
        <form class="cp" method="GET" action="{{ $index }}">
            <span class="crumb">{{ in_array($slug, ['obat', 'gudang'], true) ? 'Farmasi & Stok' : 'Master Data' }} / <b>{{ $halaman }}</b></span>
            @foreach (['tab' => $tab, 'arsip' => $arsip ? 1 : '', 'ukuran' => $ukuran] as $n => $v)
                <input type="hidden" name="{{ $n }}" value="{{ $v }}">
            @endforeach
            <x-button variant="primary" @click="baru()"><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Data</x-button>
            @if ($ekspor ?? false)
                <a class="btn" href="{{ route('master.'.$slug.'.ekspor', array_filter(['q' => $q, 'tab' => $tab, 'arsip' => $arsip ? 1 : null])) }}"><i class="fa-solid fa-file-excel" aria-hidden="true"></i> Export Excel</a>
            @endif
            @if ($impor ?? false)
                <button type="button" class="btn" @click="$dispatch('impor-master')"><i class="fa-solid fa-file-arrow-up" aria-hidden="true"></i> Import Excel</button>
            @endif
            @if ($referensi)
                <button type="button" class="btn" @click="$dispatch('referensi-pcare')"><i class="fa-solid fa-cloud-arrow-down" aria-hidden="true"></i> Referensi {{ $referensi }} PCare</button>
            @endif
            @if ($slug === 'nakes')
                <button type="button" class="btn" @click="$dispatch('jadwal-hfis')"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i> Jadwal HFIS BPJS</button>
                <button type="submit" class="btn" form="sinkron-satusehat" x-data="{ sibuk: false }" :disabled="sibuk" @click="$nextTick(() => sibuk = true)">
                    <i class="fa-solid fa-arrows-rotate" :class="sibuk && 'fa-spin'" aria-hidden="true"></i> <span x-text="sibuk ? 'Menyinkronkan…' : 'Sinkronisasi SatuSehat'">Sinkronisasi SatuSehat</span>
                </button>
            @endif
            <div class="search !order-4 !ml-auto !flex-[0_1_360px] !min-w-[240px]">
                <input class="sin" name="q" value="{{ $q }}" placeholder="Cari…" aria-label="Cari data">
                <button type="submit" class="border-0 bg-transparent" aria-label="Cari"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>
            </div>
        </form>

        @if ($slug === 'nakes')
            <form id="sinkron-satusehat" method="POST" action="{{ route('master.nakes.satusehat') }}">@csrf</form>
        @endif

        @if ($impor ?? false)
            <x-impor-master :slug="$slug" :entitas="$entitas" />
        @endif

        @if ($referensi)
            <x-referensi-pcare :jenis="$slug" :label="$referensi" />
        @endif
        @if ($slug === 'nakes')
            <x-jadwal-hfis />
        @endif

        @if ($tabs)
            <nav class="tbar">
                @foreach ($tabs as $nilai => $t)
                    <a @class(['tb', 'on' => $tab === (string) $nilai]) href="{{ $ke(['tab' => $nilai]) }}">{{ $t['label'] }}<span class="n">{{ $t['jumlah'] }}</span></a>
                @endforeach
            </nav>
        @endif

        <form class="flex flex-wrap items-center gap-3 border-b border-[#BFE0CB] bg-[#E3F3E9] px-6 py-2" x-show="pilih.length" x-cloak>
            <b x-text="pilih.length + ' data dipilih'"></b>
            <x-button variant="danger" class="sm" @click="hapus(pilih)"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> Hapus</x-button>
            <x-button class="sm" @click="pilih = []"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal pilih</x-button>
        </form>

        <main class="flex flex-col gap-3 px-6 py-4">
            <div class="sheet overflow-x-auto">
                <div class="min-w-[1140px]">
                    <div class="gr {{ $grid }}">
                        <div class="gh"><input type="checkbox" class="size-5" aria-label="Pilih semua" @change="semua($event.target.checked)"></div>
                        @foreach ($tabel as $nama => $def)
                            <div @class(['gh', 'r' => $def['num'] ?? false])>
                                <a class="hs" href="{{ $ke(['urut' => $nama, 'arah' => $urut === $nama && $arah === 'asc' ? 'desc' : null]) }}">
                                    {{ $def['label'] }}<span aria-hidden="true">{{ $urut === $nama ? ($arah === 'asc' ? '▲' : '▼') : '↕' }}</span>
                                </a>
                            </div>
                        @endforeach
                        <div class="gh r">Aksi</div>
                    </div>
                    @foreach ($baris as $b)
                        <div class="gr {{ $grid }}">
                            <div class="gc"><input type="checkbox" class="size-5" value="{{ $b['id'] }}" x-model="pilih" aria-label="Pilih baris"></div>
                            @foreach ($b['sel'] as $i => $sel)
                                <div @class(['gc', 'r' => $sel['num']])>
                                    @if ($i === 0)
                                        <button type="button" class="lk" @click="ubah(@js($b['id']))">{{ $sel['teks'] }}</button>
                                    @elseif ($sel['badge'])
                                        <span class="badge {{ $sel['badge'] }}">{{ $sel['teks'] }}</span>
                                    @else
                                        <span>{{ $sel['teks'] }}</span>
                                    @endif
                                </div>
                            @endforeach
                            <div class="gc act">
                                @if ($b['tautan'])
                                    <a class="btn sm p" href="{{ $b['tautan'][1] }}"><i class="fa-solid {{ $b['tautan'][2] ?? 'fa-calendar-check' }}" aria-hidden="true"></i> {{ $b['tautan'][0] }}</a>
                                @endif
                                <button type="button" class="btn sm" @click="ubah(@js($b['id']))"><i class="fa-solid fa-pen" aria-hidden="true"></i> Ubah</button>
                                <button type="button" class="btn sm d" @click="hapus([@js($b['id'])])"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> Hapus</button>
                            </div>
                        </div>
                    @endforeach
                    @if (! $baris)
                        <div class="muted p-9 text-center">Tidak ada data. Klik <b>Baru</b> untuk menambah.</div>
                    @endif
                </div>
            </div>

            <div class="sheet flex flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-2.5">
                <label class="flex items-center gap-2 text-[13px]">
                    Tampilkan
                    <select class="sel2" aria-label="Jumlah data per halaman" @change="location.href = $event.target.value">
                        @foreach ([5, 10, 25, 50, 100] as $n)
                            <option value="{{ $ke(['ukuran' => $n]) }}" @selected($ukuran === $n)>{{ $n }}</option>
                        @endforeach
                    </select>
                    data per halaman
                </label>
                <span class="muted text-[13px]">{{ $daftar->total() ? "Menampilkan {$daftar->firstItem()}–{$daftar->lastItem()} dari {$daftar->total()} data" : 'Tidak ada data' }}</span>
                <div class="flex flex-wrap items-center gap-1.5">
                    <a @class(['pg', 'off' => $pg === 1]) href="{{ $daftar->url(1) }}" aria-label="Halaman pertama">«</a>
                    <a @class(['pg', 'off' => $pg === 1]) href="{{ $daftar->url(max(1, $pg - 1)) }}">‹ Sebelumnya</a>
                    @foreach ($nomor as $i => $n)
                        @if ($i && $n - $nomor[$i - 1] > 1)
                            <span class="pg gap">…</span>
                        @endif
                        <a @class(['pg', 'on' => $n === $pg]) href="{{ $daftar->url($n) }}">{{ $n }}</a>
                    @endforeach
                    <a @class(['pg', 'off' => $pg === $akhir]) href="{{ $daftar->url(min($akhir, $pg + 1)) }}">Berikutnya ›</a>
                    <a @class(['pg', 'off' => $pg === $akhir]) href="{{ $daftar->url($akhir) }}" aria-label="Halaman terakhir">»</a>
                </div>
            </div>
            <div class="alert b"><span>Klik <b>Baru</b> untuk menambah, klik nama untuk mengubah, centang baris lalu <b>Hapus</b>. {{ $catatan }}</span></div>
        </main>

        {{-- Modal tambah / ubah --}}
        <div class="ov !fixed z-40 overflow-y-auto" x-show="modal" x-cloak @keydown.escape.window="modal = null">
            <div class="mod" role="dialog" aria-modal="true">
                <div class="mh">
                    <span x-text="(modal?.id ? 'Ubah: ' : 'Baru: ') + @js($entitas)"></span>
                    <x-button class="sm" @click="modal = null" aria-label="Tutup">&times;</x-button>
                </div>
                <form method="POST" :action="modal?.id ? url + '/' + modal.id : url">
                    @csrf
                    <input type="hidden" name="_method" value="PUT" :disabled="!modal?.id">
                    <input type="hidden" name="_modal" :value="modal?.id ?? 'baru'">
                    <div class="mb">
                        @if ($errors->any())
                            <div class="alert r fw" role="alert">{{ $errors->first() }}</div>
                        @endif
                        @foreach ($kolom as $nama => $def)
                            @php($type = $def['type'] ?? 'text')
                            <div class="{{ ($def['full'] ?? false) ? 'fw' : 'fh' }}">
                                <div class="lbl">{{ $def['label'] }}@if (in_array('required', $def['rules'], true))<span class="text-[#B42318]">*</span>@endif</div>
                                @if ($type === 'chips')
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($def['options'] as $nilai => $teks)
                                            <label class="chip"><input type="radio" class="sr-only" name="{{ $nama }}" value="{{ $nilai }}" x-model="vals.{{ $nama }}">{{ $teks }}</label>
                                        @endforeach
                                    </div>
                                @elseif ($type === 'select')
                                    <select @class(['inp', 'bad' => $errors->has($nama)]) name="{{ $nama }}" x-model="vals.{{ $nama }}" aria-label="{{ $def['label'] }}">
                                        <option value="">Pilih {{ $def['label'] }}</option>
                                        @foreach ($def['options'] as $nilai => $teks)
                                            <option value="{{ $nilai }}">{{ $teks }}</option>
                                        @endforeach
                                    </select>
                                @elseif (isset($def['lihat']) || isset($def['mata']))
                                    <div class="relative" x-data="sandi(@js($nama), @js(isset($def['lihat']) ? route($def['lihat'], '__id__') : ''), @js(\App\Models\Integrasi::MASK))">
                                        <input @class(['inp !pr-11', 'bad' => $errors->has($nama)]) :type="tampak ? 'text' : 'password'" name="{{ $nama }}" x-model="vals.{{ $nama }}" @focus="kosongkan()" @blur="pulihkan()" placeholder="{{ $def['ph'] ?? '' }}" aria-label="{{ $def['label'] }}" autocomplete="new-password">
                                        <button type="button" class="absolute top-1/2 right-2 -translate-y-1/2 cursor-pointer border-0 bg-white px-2 py-1.5 text-utama" @click="lihat()" :aria-label="tampak ? 'Sembunyikan password' : 'Tampilkan password'" :title="tampak ? 'Sembunyikan' : 'Tampilkan'">
                                            <i class="fa-solid" :class="tampak ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                @else
                                    <input @class(['inp', 'bad' => $errors->has($nama)]) type="{{ $type }}" name="{{ $nama }}" x-model="vals.{{ $nama }}" placeholder="{{ $def['ph'] ?? '' }}" aria-label="{{ $def['label'] }}" @if ($type === 'password') autocomplete="new-password" @elseif (isset($def['autocomplete'])) autocomplete="{{ $def['autocomplete'] }}" @endif>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div class="mf">
                        <x-button type="submit" variant="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan &amp; Tutup</x-button>
                        @if ($slug !== 'pengguna')
                            <x-button type="submit" name="lagi" value="1" x-show="!modal?.id"><i class="fa-solid fa-plus" aria-hidden="true"></i> Simpan &amp; Tambah Lagi</x-button>
                        @endif
                        <x-button @click="modal = null"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Tutup</x-button>
                        <span class="ml-auto"></span>
                        @if ($slug === 'pengguna')
                            <x-button type="submit" form="aksi-baris" x-show="modal?.id" ::formaction="url + '/' + modal?.id + '/password'"><i class="fa-solid fa-key" aria-hidden="true"></i> Reset Password</x-button>
                        @endif
                    </div>
                </form>
                <form id="aksi-baris" method="POST">@csrf</form>
            </div>
        </div>

        {{-- Konfirmasi hapus --}}
        <div class="ov !fixed z-50" x-show="konfirmasi" x-cloak>
            <div class="mod !max-w-[480px]" role="alertdialog" aria-modal="true">
                <div class="mh"><span x-text="konfirmasi?.semuaDipakai ? 'Data Tidak Dapat Dihapus' : 'Konfirmasi Hapus'"></span></div>
                <div class="mb !flex-col">
                    <div x-show="!konfirmasi?.semuaDipakai" x-text="'Hapus ' + konfirmasi?.ids.length + ' data? Tindakan ini tidak dapat dibatalkan.'"></div>
                    <div class="alert o" x-show="konfirmasi?.adaDipakai">Data yang sudah dipakai tidak dihapus agar riwayat pelayanan tetap utuh, melainkan {{ $arsipKata === 'Nonaktif' ? 'dinonaktifkan' : 'diarsipkan' }}.</div>
                </div>
                <form class="mf justify-end" method="POST" action="{{ route("master.$slug.hapus") }}">
                    @csrf
                    <template x-for="id in konfirmasi?.ids ?? []" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
                    <x-button @click="konfirmasi = null"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal</x-button>
                    <x-button type="submit" variant="danger"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> <span x-text="konfirmasi?.semuaDipakai ? '{{ $arsipAksi }}' : 'Hapus'">Hapus</span></x-button>
                </form>
            </div>
        </div>

        <x-notifikasi />
    </div>
</x-dynamic-component>
