@php($grid = 'grid-cols-[44px_110px_minmax(0,1.4fr)_170px_140px_90px_minmax(0,1fr)_400px]')
<x-layouts.pendaftaran title="Database Pasien">
    <div x-data="{ hapus: null, impor: false }">
        <form class="cp" method="GET" action="{{ route('pasien.index') }}">
            <span class="crumb">Pendaftaran & Kunjungan / <b>Database Pasien</b></span>
            <a class="btn p" href="{{ route('pasien.create') }}">Baru</a>
            <a class="btn" href="{{ route('pasien.ekspor', array_filter(['q' => $q, 'arsip' => $arsip ? 1 : null])) }}"><i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i> Ekspor Excel</a>
            <button type="button" class="btn" @click="impor = true"><i class="fa-solid fa-file-arrow-up" aria-hidden="true"></i> Impor Excel</button>
            <div class="search !order-4 !ml-auto !flex-[0_1_540px] !min-w-[240px]">
                <input type="hidden" name="arsip" value="{{ $arsip ? 1 : 0 }}">
                <input class="sin" name="q" value="{{ $q }}" placeholder="Cari nama, No. RM, NIK, No. BPJS, tgl lahir dd-mm-yyyy…" aria-label="Cari pasien">
                <button type="submit" class="border-0 bg-transparent" aria-label="Cari"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>
            </div>
        </form>
        <main class="flex flex-col gap-3 px-6 py-4">
            @if (session('galat_impor'))
                <div class="alert o" role="alert">
                    <ul class="m-0 list-disc pl-5">
                        @foreach (session('galat_impor') as $g)
                            <li>{{ $g }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div class="sheet overflow-x-auto">
                <div class="min-w-[1300px]">
                    <div class="gr {{ $grid }}">
                        <div class="gh"></div>
                        <x-kolom-urut kunci="no_rm" :urut="$urut" :arah="$arah">No. RM</x-kolom-urut>
                        <x-kolom-urut kunci="nama" :urut="$urut" :arah="$arah">Nama Pasien</x-kolom-urut>
                        <x-kolom-urut kunci="nik" :urut="$urut" :arah="$arah">NIK</x-kolom-urut>
                        <x-kolom-urut kunci="no_bpjs" :urut="$urut" :arah="$arah">No. BPJS</x-kolom-urut>
                        <x-kolom-urut kunci="umur" :urut="$urut" :arah="$arah">Umur / JK</x-kolom-urut>
                        <div class="gh"><span class="hs">Desa / Kelurahan</span></div>
                        <div class="gh r">Aksi</div>
                    </div>
                    @forelse ($daftar as $p)
                        <div class="gr {{ $grid }}">
                            <div class="gc"><span class="av !size-6 !text-[10px]" aria-hidden="true">{{ mb_strtoupper(mb_substr($p->nama, 0, 1)) }}</span></div>
                            <div class="gc nw"><a class="lk" href="{{ route('pasien.show', $p->id) }}">{{ $p->no_rm }}</a></div>
                            <div class="gc">{{ $p->nama }}</div>
                            <div class="gc">{{ $p->nik ?? '—' }}</div>
                            <div class="gc">{{ $p->no_bpjs ?? '—' }}</div>
                            <div class="gc nw">{{ $p->tgl_lahir->age }} th / {{ $p->jk }}</div>
                            <div class="gc">{{ $desa[$p->wilayah_kode] ?? '—' }}</div>
                            <div class="gc act">
                                <a class="btn sm" href="{{ route('pasien.show', $p->id) }}">Detail</a>
                                @unless ($p->arsip)
                                    <a class="btn sm p" href="{{ route('kunjungan.daftar', ['pasien' => $p->id]) }}">Daftar Kunjungan</a>
                                @endunless
                                <a class="btn sm" href="{{ route('pasien.edit', $p->id) }}"><i class="fa-solid fa-pen" aria-hidden="true"></i> Ubah</a>
                                @if ($p->arsip)
                                    <form method="POST" action="{{ route('pasien.arsip', $p->id) }}">
                                        @csrf
                                        <button type="submit" class="btn sm">Aktifkan</button>
                                    </form>
                                @else
                                    <button type="button" class="btn sm d" @click="hapus = @js(['url' => route('pasien.arsip', $p->id), 'nama' => $p->nama])"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> Hapus</button>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="muted p-9 text-center">Pasien tidak ditemukan.</div>
                    @endforelse
                </div>
            </div>
            <x-paginasi :daftar="$daftar" :ukuran="$ukuran" />
        </main>
        <div class="ov !fixed z-50" x-show="hapus" x-cloak>
            <div class="mod !max-w-[480px]" role="alertdialog" aria-modal="true">
                <div class="mh">Konfirmasi Hapus</div>
                <div class="mb !flex-col">
                    <div x-text="'Hapus data pasien ' + hapus?.nama + '?'"></div>
                    <div class="alert o">Data pasien tidak dihapus permanen, melainkan diarsipkan dan bisa dipulihkan dari Konfigurasi › Lain-lain › Audit Trail.</div>
                </div>
                <form class="mf justify-end" method="POST" :action="hapus?.url">
                    @csrf
                    <x-button @click="hapus = null">Batal</x-button>
                    <x-button type="submit" variant="danger">Hapus</x-button>
                </form>
            </div>
        </div>
        <div class="ov !fixed z-50" x-show="impor" x-cloak @keydown.escape.window="impor = false">
            <div class="mod !max-w-[520px]" role="dialog" aria-modal="true" aria-label="Impor pasien dari Excel">
                <div class="mh"><span>Impor Pasien dari Excel</span><x-button class="sm" @click="impor = false" aria-label="Tutup">&times;</x-button></div>
                <form method="POST" action="{{ route('pasien.impor') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="mb !flex-col gap-3">
                        <p class="m-0">Unggah berkas <b>.xlsx</b> sesuai templat. Baris yang tidak valid atau NIK-nya sudah terdaftar dilewati, sisanya tetap diimpor. Maksimal 2.000 baris.</p>
                        <a class="lk" href="{{ route('pasien.templat') }}"><i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i> Unduh templat impor</a>
                        <input class="inp" type="file" name="berkas" accept=".xlsx" required aria-label="Berkas Excel">
                    </div>
                    <div class="mf justify-end">
                        <x-button @click="impor = false">Batal</x-button>
                        <x-button type="submit" variant="primary"><i class="fa-solid fa-file-arrow-up" aria-hidden="true"></i> Impor</x-button>
                    </div>
                </form>
            </div>
        </div>
        <x-notifikasi />
    </div>
</x-layouts.pendaftaran>
