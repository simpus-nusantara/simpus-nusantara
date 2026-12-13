@php
    $v = fn (string $n, $d = '') => (string) old($n, $pasien?->getAttribute($n) ?? $d);
    $awal = [
        'nik' => $v('nik'), 'nama' => $v('nama'), 'tempat_lahir' => $v('tempat_lahir'), 'alamat' => $v('alamat'), 'no_kk' => $v('no_kk'),
        'tgl_lahir' => (string) old('tgl_lahir', $pasien?->tgl_lahir->format('Y-m-d') ?? ''), 'wilayah' => (string) (end($rantai) ?: ''),
    ];
    $chips = [
        'jk' => ['L' => 'Laki-laki', 'P' => 'Perempuan'],
        'gol_darah' => ['' => '-', 'A' => 'A', 'B' => 'B', 'AB' => 'AB', 'O' => 'O'],
        'hubungan_keluarga' => array_combine($h = ['Kepala Keluarga', 'Istri', 'Suami', 'Anak', 'Lainnya'], $h),
    ];
    $tautan = ['bpjs' => route('pasien.cek.bpjs'), 'satusehat' => route('pasien.cek.satusehat')];
@endphp
<x-layouts.pendaftaran :title="$pasien ? 'Ubah Data Pasien' : 'Pendaftaran Pasien Baru'">
    <div class="cp">
        <span class="crumb"><a href="{{ route('pasien.index') }}">Database Pasien</a> / <b>{{ $pasien ? 'Ubah: '.$pasien->nama : 'Pendaftaran Pasien Baru' }}</b></span>
        <span class="muted ml-auto text-[13px]">{{ $pasien ? 'No. RM '.$pasien->no_rm : 'No. RM dibuat otomatis saat disimpan' }}</span>
    </div>
    <form method="POST" action="{{ $pasien ? route('pasien.update', $pasien->id) : route('pasien.store') }}" x-data="pasienForm(@js($awal), @js($tautan))" @input="berubah($event)" @change="$nextTick(() => cekWilayah($el.closest('form')))">
        @csrf
        @if ($pasien)
            @method('PUT')
        @endif
        <input type="hidden" name="ihs" value="{{ $v('ihs') }}">
        <div class="flex flex-col items-start gap-6 px-6 py-5 lg:flex-row">
            <aside class="side max-lg:!static max-lg:!w-full">
                <div class="sheet p-4">
                    <div class="font-bold">Kelengkapan Data</div>
                    <div class="muted mb-2 text-[13px]" x-text="terisi() + ' dari 2 bagian wajib terisi'"></div>
                    <div class="pbar"><div class="pfill" :class="['', 'w1', 'w3'][terisi()]"></div></div>
                    @foreach (['identitas()' => 'Identitas Pasien', 'domisili()' => 'Alamat Domisili', 'kk()' => 'Kartu Keluarga'] as $cek => $label)
                        <div class="stp">
                            <span class="sdot" :class="{{ $cek }} && 'done'" x-text="{{ $cek }} ? '✓' : '{{ $loop->iteration }}'">{{ $loop->iteration }}</span>
                            <span class="stxt">{{ $label }}</span>
                            @if ($loop->last)<span class="sopt">opsional</span>@endif
                        </div>
                    @endforeach
                </div>
                <div class="alert b"><span>Kolom bertanda <b class="text-[#B42318]">*</b> wajib diisi. Data minimum mengikuti Permenkes 31/2019 (nama sesuai KTP, NIK, NKK).</span></div>
            </aside>

            <div class="flex w-full min-w-0 flex-1 flex-col gap-4">
                <x-pesan />
                <section class="pcard">
                    <div class="phead"><span class="pnum">1</span><div><div class="ptitle">Identitas Pasien</div><div class="psub">Sesuai KTP / kartu identitas</div></div><span class="ptag">WAJIB</span></div>
                    <div class="pbody">
                        <label class="chip self-start"><input type="checkbox" class="sr-only" x-model="tanpaNik" @change="aturNik()">Pasien tidak membawa identitas (NIK menyusul)</label>
                        <div class="pg6">
                            <x-isian-pasien class="c2" nama="nik" label="NIK (16 digit)" :wajib="true" x-model="nik" ::readonly="tanpaNik" placeholder="16 digit angka" inputmode="numeric" maxlength="16" />
                            <x-isian-pasien class="c2" nama="no_bpjs" label="No. Kartu BPJS (13 digit, opsional)" :value="$v('no_bpjs')" placeholder="0001234567890" inputmode="numeric" maxlength="13" />
                            <x-isian-pasien class="c2" nama="nama" label="Nama Lengkap" :wajib="true" x-model="nama" placeholder="sesuai KTP" />
                            <div>
                                <div class="lbl">Jenis Kelamin</div>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($chips['jk'] as $nilai => $teks)
                                        <label class="chip"><input type="radio" class="sr-only" name="jk" value="{{ $nilai }}" @checked($v('jk', 'P') === $nilai)>{{ $teks }}</label>
                                    @endforeach
                                </div>
                            </div>
                            <x-isian-pasien class="c3" nama="tempat_lahir" label="Tempat Lahir" :wajib="true" x-model="tempat_lahir" placeholder="kota / kabupaten" />
                            <x-isian-pasien class="c3" nama="tgl_lahir" label="Tanggal Lahir" type="date" :wajib="true" x-model="tgl_lahir" />
                            <div>
                                <div class="lbl">Golongan Darah</div>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($chips['gol_darah'] as $nilai => $teks)
                                        <label class="chip"><input type="radio" class="sr-only" name="gol_darah" value="{{ $nilai }}" @checked($v('gol_darah') === (string) $nilai)>{{ $teks }}</label>
                                    @endforeach
                                </div>
                            </div>
                            <x-isian-pasien class="c3" nama="telepon" label="No. HP" :value="$v('telepon')" placeholder="08…" />
                        </div>
                    </div>
                </section>

                <section class="pcard">
                    <div class="phead"><span class="pnum">2</span><div><div class="ptitle">Alamat Domisili</div><div class="psub">Terstruktur sesuai kode wilayah administrasi</div></div><span class="ptag">WAJIB</span></div>
                    <div class="pbody">
                        <x-wilayah :rantai="$rantai" />
                        <div class="pg6">
                            <x-isian-pasien class="c4" nama="alamat" label="Nama Jalan" :wajib="true" x-model="alamat" placeholder="mis. Jl. Melati" />
                            <x-isian-pasien class="c1" nama="rt" label="RT" :value="$v('rt')" placeholder="003" maxlength="3" />
                            <x-isian-pasien class="c1" nama="rw" label="RW" :value="$v('rw')" placeholder="005" maxlength="3" />
                        </div>
                    </div>
                </section>

                <section class="pcard">
                    <div class="phead"><span class="pnum">3</span><div><div class="ptitle">Kartu Keluarga</div><div class="psub">Mengelompokkan pasien dalam satu berkas keluarga</div></div><span class="ptag o">OPSIONAL</span></div>
                    <div class="pbody">
                        <div class="pg2">
                            <x-isian-pasien nama="no_kk" label="No. KK (16 digit)" x-model="no_kk" placeholder="3201…" inputmode="numeric" maxlength="16" />
                            <div>
                                <div class="lbl">Hubungan dalam Keluarga</div>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($chips['hubungan_keluarga'] as $nilai => $teks)
                                        <label class="chip"><input type="radio" class="sr-only" name="hubungan_keluarga" value="{{ $nilai }}" @checked($v('hubungan_keluarga', 'Kepala Keluarga') === $nilai)>{{ $teks }}</label>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
        <div class="abar">
            <span class="muted" x-text="terisi() + ' dari 2 bagian wajib terisi'"></span>
            <a class="btn ml-auto" href="{{ $pasien ? route('pasien.show', $pasien->id) : route('pasien.index') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal</a>
            @unless ($pasien)
                <button type="submit" class="btn" name="daftarkan" value="1"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Simpan &amp; Daftarkan Kunjungan</button>
            @endunless
            <x-button type="submit" variant="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan</x-button>
        </div>
    </form>
</x-layouts.pendaftaran>
