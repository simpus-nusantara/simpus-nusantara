@php
    $nik = $pasien->nik === '0000000000000000' ? 'menyusul' : ($pasien->nik ?? '—');
    $jk = $pasien->jk === 'L' ? 'Laki-laki' : 'Perempuan';
    $inisial = mb_strtoupper(collect(explode(' ', $pasien->nama))->take(2)->map(fn ($k) => mb_substr($k, 0, 1))->implode(''));
    $info = [
        'NIK' => $nik, 'Nama sesuai KTP' => $pasien->nama,
        'Tempat, Tanggal Lahir' => trim(($pasien->tempat_lahir ?? '—').', '.$pasien->tgl_lahir->format('d-m-Y').' ('.$pasien->tgl_lahir->age.' tahun)'),
        'No. Kartu BPJS' => $pasien->no_bpjs ?? '—', 'Jenis Kelamin' => $jk, 'Golongan Darah' => $pasien->gol_darah ?? '—',
        'Alamat' => trim($pasien->alamat.($pasien->rt ? ", RT {$pasien->rt}" : '').($pasien->rw ? " / RW {$pasien->rw}" : '')) ?: '—', 'No. HP' => $pasien->telepon ?? '—',
        'Provinsi' => $wilayah[0] ?? '—', 'Kabupaten / Kota' => $wilayah[1] ?? '—', 'Kecamatan' => $wilayah[2] ?? '—', 'Desa / Kelurahan' => $wilayah[3] ?? '—',
        'Kode Wilayah' => $pasien->wilayah_kode ?? '—', 'No. KK' => $pasien->no_kk ?? '—',
    ];
@endphp
<x-layouts.pendaftaran :title="$pasien->nama">
    <div class="cp">
        <span class="crumb"><a href="{{ route('pasien.index') }}">Database Pasien</a> / <b>{{ $pasien->nama }}</b></span>
        <a class="btn" href="{{ route('pasien.index') }}">‹ Kembali ke Daftar</a>
        <span class="muted ml-auto text-[13px]">Terdaftar {{ $pasien->created_at->format('d-m-Y') }}</span>
    </div>
    <main class="flex flex-col gap-4 px-6 py-5" x-data="{ tab: 'ringkasan' }">
        <div class="sheet flex flex-wrap items-center gap-5 p-7 print:hidden">
            <span class="av !size-[72px] !text-2xl">{{ $inisial }}</span>
            <div class="min-w-0">
                <h1 class="m-0 text-[26px] font-bold">{{ $pasien->nama }}</h1>
                <div class="muted">No. RM <b class="text-[#1F2933]">{{ $pasien->no_rm }}</b> · {{ $pasien->tgl_lahir->age }} th · {{ $jk }}</div>
                <span class="badge mt-1 {{ $pasien->arsip ? 'b-n' : 'b-g' }}">{{ $pasien->arsip ? 'Arsip' : 'Aktif' }}</span>
                @if ($pasien->alergi)
                    <span class="badge b-r mt-1">Alergi: {{ $pasien->alergi }}</span>
                @endif
            </div>
            <div class="ml-auto flex flex-wrap gap-2">
                @unless ($pasien->arsip)
                    <a class="btn p" href="{{ route('kunjungan.daftar', ['pasien' => $pasien->id]) }}">Daftar Kunjungan</a>
                @endunless
                <a class="btn" href="{{ route('pasien.edit', $pasien->id) }}">Ubah Data</a>
                <button type="button" class="btn" onclick="window.print()">Cetak Kartu</button>
            </div>
        </div>
        <div class="flex flex-col items-start gap-6 lg:flex-row">
            <div class="sheet w-full min-w-0 flex-1 print:hidden">
                <div class="tbar">
                    @foreach (['ringkasan' => 'Ringkasan', 'riwayat' => 'Riwayat Kunjungan', 'alergi' => 'Alergi & Catatan Klinis', 'keluarga' => 'Keluarga'] as $kunci => $label)
                        <button type="button" class="tb up" :class="tab === '{{ $kunci }}' && 'on'" @click="tab = '{{ $kunci }}'">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="grid gap-x-6 gap-y-4 p-6 md:grid-cols-2" x-show="tab === 'ringkasan'">
                    @foreach ($info as $label => $nilai)
                        <div><div class="lbl">{{ $label }}</div><div class="text-[15px]">{{ $nilai }}</div></div>
                    @endforeach
                </div>
                <div class="overflow-x-auto" x-show="tab === 'riwayat'" x-cloak>
                    <table class="l">
                        <thead><tr><th>Tanggal</th><th>No. Antrean</th><th>Poli</th><th>Dokter</th><th>Penjamin</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse ($riwayat as $k)
                                <tr><td>{{ $k->tanggal->format('d-m-Y') }}</td><td>{{ $k->no_antrean }}</td><td>{{ $k->poli->nama }}</td><td>{{ $k->nakes?->nama ?? '—' }}</td><td>{{ $k->jaminan }}</td><td>{{ $k->tahap->label() }}</td></tr>
                            @empty
                                <tr><td colspan="6" class="muted py-7 text-center">Belum pernah berkunjung.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <form class="flex flex-col gap-3 p-6" method="POST" action="{{ route('pasien.alergi', $pasien->id) }}" x-show="tab === 'alergi'" x-cloak>
                    @csrf
                    @method('PUT')
                    <label><div class="lbl">Alergi (obat, makanan)</div><input class="inp" name="alergi" value="{{ $pasien->alergi }}" maxlength="255" placeholder="mis. Obat: Penisilin"></label>
                    <x-button type="submit" variant="primary" class="self-start">Simpan</x-button>
                </form>
                <div class="overflow-x-auto" x-show="tab === 'keluarga'" x-cloak>
                    <table class="l">
                        <thead><tr><th>Nama</th><th>Hubungan</th><th>No. RM</th><th>Umur</th></tr></thead>
                        <tbody>
                            @forelse ($keluarga as $anggota)
                                <tr><td><a class="lk" href="{{ route('pasien.show', $anggota->id) }}">{{ $anggota->nama }}</a></td><td>{{ $anggota->hubungan_keluarga ?? '—' }}</td><td>{{ $anggota->no_rm }}</td><td>{{ $anggota->tgl_lahir->age }} th</td></tr>
                            @empty
                                <tr><td colspan="4" class="muted py-7 text-center">Belum ada anggota lain pada No. KK ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            <aside class="flex w-full flex-col gap-4 lg:w-[340px]">
                <div class="rounded-xl border-2 border-utama bg-white p-5">
                    <div class="muted text-[13px] uppercase">Kartu Puskesmas · {{ auth()->user()->puskesmas->nama }}</div>
                    <div class="text-xl font-bold">{{ $pasien->nama }}</div>
                    <div>NIK <b>{{ $nik }}</b></div>
                    <div>NKK <b>{{ $pasien->no_kk ?? '—' }}</b></div>
                    <div>No. RM <b>{{ $pasien->no_rm }}</b></div>
                </div>
                <div class="sheet flex flex-col gap-2 p-5 print:hidden">
                    <div class="sh2">Ringkasan Layanan</div>
                    <div class="sr"><span>Total kunjungan</span><b>{{ $jumlah }} kali</b></div>
                    <div class="sr"><span>Kunjungan terakhir</span><b>{{ $riwayat->first()?->tanggal->format('d-m-Y') ?? '—' }}</b></div>
                    <div class="sr"><span>Penjamin terakhir</span><b>{{ $riwayat->first()?->jaminan ?? '—' }}</b></div>
                </div>
            </aside>
        </div>
        <x-notifikasi />
    </main>
</x-layouts.pendaftaran>
