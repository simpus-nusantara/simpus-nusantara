@php
    $mask = fn (?string $n) => $n ? substr($n, 0, 4).'••••••••'.substr($n, -4) : 'belum ada';
    $inisial = fn (string $n) => mb_strtoupper(collect(explode(' ', $n))->take(2)->map(fn ($k) => mb_substr($k, 0, 1))->implode(''));
@endphp
<x-layouts.pendaftaran title="Pendaftaran & Kunjungan — Pendaftaran Kunjungan">
    <div class="cp">
        <span class="crumb"><a href="{{ route('modul.pendaftaran') }}">Kunjungan Hari Ini</a> / <b>Pendaftaran Kunjungan</b></span>
        @if ($pasien)
            <span class="badge b-g">Pasien terpilih: {{ $pasien->nama }} ({{ $pasien->no_rm }})</span>
        @endif
        <span class="muted ml-auto text-[13px]">{{ $sekarang->translatedFormat('l, j F Y') }}</span>
    </div>

    @if (! $pasien)
        <main class="flex flex-col items-start gap-6 px-6 py-4 lg:flex-row">
            <section class="pcard w-full flex-1">
                <div class="phead"><span class="pnum">1</span><div><div class="ptitle">Pasien</div><div class="psub">Cari pasien terdaftar</div></div><span class="ptag">WAJIB</span></div>
                <div class="pbody">
                    <form method="GET" action="{{ route('kunjungan.daftar') }}">
                        <input class="inp" name="q" value="{{ $q }}" placeholder="Ketik NIK, No. RM, atau nama pasien… lalu Enter" aria-label="Cari pasien" autofocus onfocus="this.setSelectionRange(this.value.length, this.value.length)">
                    </form>
                    <div class="muted text-[13px]">{{ $q === '' ? 'Pasien terbaru (ketik untuk mencari)' : $hasil->count().' pasien ditemukan' }}</div>
                    @foreach ($hasil as $p)
                        <div class="flex flex-wrap items-center gap-3 rounded-lg border border-[#D9DFE5] p-4">
                            <span class="av">{{ $inisial($p->nama) }}</span>
                            <div class="min-w-0 flex-1">
                                <div><b>{{ $p->nama }}</b> · {{ $p->no_rm }}</div>
                                <div class="muted text-[13px]">{{ $p->tgl_lahir->age }} th · {{ $p->jk }} · NIK {{ $mask($p->nik) }}</div>
                            </div>
                            <a class="btn p" href="{{ route('kunjungan.daftar', ['pasien' => $p->id]) }}">Pilih</a>
                        </div>
                    @endforeach
                    <a class="lg-link self-start" href="{{ route('pasien.create') }}">Daftarkan sebagai pasien baru →</a>
                </div>
            </section>
            <aside class="sheet w-full p-5 lg:w-[340px]">
                <div class="sh2">Pasien Terpilih</div>
                <div class="muted">Belum ada pasien dipilih. Cari pasien di sebelah kiri.</div>
            </aside>
        </main>
    @else
        @php
            $vals = [
                'jenis' => old('jenis', 'Kunjungan Sakit'),
                'tanggal' => old('tanggal', $sekarang->toDateString()), 'jaminan' => old('jaminan', $pasien->jaminan),
                'pj_hubungan' => old('pj_hubungan', 'Pasien Sendiri'), 'pj_nama' => old('pj_nama', $pasien->nama),
            ];
        @endphp
        <form class="flex flex-col items-start gap-6 px-6 py-4 lg:flex-row" method="POST" action="{{ route('pasien.kunjungan', $pasien->id) }}"
            x-data="kunjunganBaru(@js(['poli' => $poli, 'jadwal' => $jadwal, 'nama' => $pasien->nama, 'vals' => $vals, 'items' => array_values(old('items', []))]))">
            @csrf
            <div class="flex w-full min-w-0 flex-1 flex-col gap-4">
                <x-pesan />
                @if ($pasien->alergi)
                    <div class="alert r justify-start" role="alert"><b>Alergi:</b> {{ $pasien->alergi }}</div>
                @endif
                <section class="pcard">
                    <div class="phead"><span class="pnum">2</span><div><div class="ptitle">Data Kunjungan</div><div class="psub">Tujuan pelayanan, penjamin, dan penanggung jawab</div></div><a class="btn sm ml-auto" href="{{ route('kunjungan.daftar') }}">Ganti Pasien</a></div>
                    <div class="pbody">
                        <div class="sh2">Tujuan Pelayanan</div>
                        <div>
                            <div class="lbl">Jenis Kunjungan</div>
                            <div class="flex flex-wrap gap-2">
                                @foreach (['Kunjungan Sakit', 'Kunjungan Sehat'] as $o)
                                    <label class="chip"><input type="radio" class="sr-only" name="jenis" value="{{ $o }}" x-model="jenis" @change="gantiJenis()">{{ $o }}</label>
                                @endforeach
                            </div>
                        </div>
                        <label class="block"><div class="lbl">Tanggal Kunjungan</div><input class="inp max-w-[260px]" type="date" name="tanggal" x-model="tanggal" max="{{ $sekarang->toDateString() }}"></label>
                        <label class="block"><div class="lbl">Keluhan Pasien <span class="text-[#B42318]">*</span></div>
                            <textarea class="inp" name="keluhan" rows="3" maxlength="500" placeholder="mis. demam dan batuk 3 hari" required>{{ old('keluhan') }}</textarea>
                            <div class="muted text-[12px]">Diisi sekali, berlaku untuk semua poli tujuan.</div>
                            @error('keluhan')<div class="mt-1 text-[12px] text-red-700">{{ $message }}</div>@enderror
                        </label>
                        @error('items')<div class="alert r justify-start" role="alert">{{ $message }}</div>@enderror
                        <template x-for="(item, i) in items" :key="i">
                            <div class="rounded-lg border border-[#D9DFE5] p-4">
                                <div class="mb-3 flex items-center justify-between">
                                    <b x-text="`Poli Tujuan ${i + 1}`"></b>
                                    <button type="button" class="btn sm d" x-show="items.length > 1" @click="hapus(i)"><i class="fa-solid fa-trash" aria-hidden="true"></i> Hapus</button>
                                </div>
                                <div class="pg2">
                                    <label><div class="lbl">Poli Tujuan</div>
                                        <select class="inp" :name="`items[${i}][poli_id]`" x-model="item.poli_id" required>
                                            <option value="">Pilih poli</option>
                                            <template x-for="p in daftarPoli(item)" :key="p.id"><option :value="p.id" x-text="p.nama" :selected="p.id === item.poli_id"></option></template>
                                        </select>
                                    </label>
                                    <label><div class="lbl">Dokter (sesuai jadwal)</div>
                                        <select class="inp" :name="`items[${i}][nakes_id]`" x-model="item.nakes_id">
                                            <option value="">— Tidak ditentukan —</option>
                                            <template x-for="d in dokter(item)" :key="d.id"><option :value="d.id" x-text="`${d.nama} (${d.jam})`" :selected="d.id === item.nakes_id"></option></template>
                                        </select>
                                    </label>
                                </div>
                            </div>
                        </template>
                        <button type="button" class="btn self-start" x-show="bisaTambah()" @click="tambah()"><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Poli</button>
                        <div class="dv">
                            <div class="sh2">Penjamin</div>
                            <div class="flex flex-wrap gap-2">
                                @foreach (['BPJS', 'Umum'] as $o)
                                    <label class="chip"><input type="radio" class="sr-only" name="jaminan" value="{{ $o }}" x-model="jaminan">{{ $o }}</label>
                                @endforeach
                            </div>
                            <label class="mt-3 block" x-show="jaminan === 'BPJS'"><div class="lbl">No. Kartu BPJS (13 digit)</div>
                                <input class="inp" name="no_bpjs" value="{{ old('no_bpjs', $pasien->no_bpjs) }}" placeholder="0001234567890" maxlength="13" inputmode="numeric" :disabled="jaminan !== 'BPJS'">
                            </label>
                        </div>
                        <div class="dv">
                            <div class="sh2">Penanggung Jawab</div>
                            <div class="lbl">Hubungan dengan Pasien</div>
                            <div class="flex flex-wrap gap-2">
                                @foreach (['Pasien Sendiri', 'Orang Tua', 'Suami / Istri', 'Anak', 'Lainnya'] as $o)
                                    <label class="chip"><input type="radio" class="sr-only" name="pj_hubungan" value="{{ $o }}" x-model="pj_hubungan" @change="gantiHubungan()">{{ $o }}</label>
                                @endforeach
                            </div>
                            <label class="mt-3 block"><div class="lbl">Nama Penanggung Jawab</div><input class="inp" name="pj_nama" x-model="pj_nama" placeholder="Nama penanggung jawab"></label>
                        </div>
                    </div>
                </section>
                <div class="flex gap-2">
                    <x-button type="submit" variant="primary"><i class="fa-solid fa-ticket" aria-hidden="true"></i> Daftarkan Kunjungan</x-button>
                    <a class="btn" href="{{ route('modul.pendaftaran') }}">Batal</a>
                </div>
            </div>
            <aside class="sheet flex w-full flex-col gap-2 p-5 lg:w-[340px]">
                <div class="sh2">Pasien Terpilih</div>
                <div class="flex items-center gap-3"><span class="av big">{{ $inisial($pasien->nama) }}</span><b>{{ $pasien->nama }}</b></div>
                <div class="sr"><span>No. RM</span><b>{{ $pasien->no_rm }}</b></div>
                <div class="sr"><span>Umur / JK</span><b>{{ $pasien->tgl_lahir->age }} th / {{ $pasien->jk }}</b></div>
                <div class="sr"><span>NIK</span><b>{{ $mask($pasien->nik) }}</b></div>
                <template x-for="(item, i) in items" :key="i">
                    <div class="sr"><span x-text="namaPoli(item)"></span><b x-text="namaDokter(item)"></b></div>
                </template>
                <div class="sr"><span>Penjamin</span><b x-text="jaminan"></b></div>
            </aside>
        </form>
    @endif
    <x-notifikasi />
</x-layouts.pendaftaran>
