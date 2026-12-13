<x-layouts.pengaturan title="Pengaturan">
        <main class="min-w-0 flex-1 px-6 py-5">
            <div>
                <x-pesan />
                <form class="sheet px-6 py-1" method="POST" action="{{ route('konfigurasi.puskesmas') }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <section class="grid gap-x-5 gap-y-3 py-5 md:grid-cols-2">
                        <div class="col-span-full font-bold">Identitas</div>
                        <x-isian nama="nama" label="Nama Puskesmas" :value="$puskesmas->nama" :wajib="true" />
                        <x-isian nama="kode_registrasi" label="Kode Registrasi (laporan)" :value="$puskesmas->kode_registrasi" />
                        <x-isian nama="kode_faskes" label="Kode Faskes Kemenkes" :value="$puskesmas->kode_faskes" placeholder="mis. P3201010101" />
                        <x-isian nama="kode_bpjs" label="Kode PPK BPJS" :value="$puskesmas->kode_bpjs" placeholder="mis. 0123R001" />
                    </section>
                    <section class="flex flex-wrap gap-x-5 gap-y-3 border-t border-[#E6EAEE] py-5">
                        <div class="w-full font-bold">Alamat</div>
                        <x-wilayah :rantai="$rantai" />
                        <div class="fw"><x-isian nama="alamat" label="Alamat Jalan / Detail (RT/RW, nomor)" :value="$puskesmas->alamat" placeholder="mis. Jl. Raya Bogor No. 12, RT 02/RW 03" /></div>
                    </section>
                    <section class="grid gap-x-5 gap-y-3 border-t border-[#E6EAEE] py-5 md:grid-cols-2">
                        <div class="col-span-full font-bold">Kontak</div>
                        <x-isian nama="telepon" label="Telepon" :value="$puskesmas->telepon" placeholder="mis. 021-8761234" />
                        <x-isian nama="email" label="Email" type="email" :value="$puskesmas->email" placeholder="mis. puskesmas@contoh.go.id" />
                        <x-isian nama="zona_waktu" label="Zona Waktu" type="select" :value="$puskesmas->zona_waktu" :wajib="true"
                            :options="['Asia/Jakarta' => 'WIB', 'Asia/Makassar' => 'WITA', 'Asia/Jayapura' => 'WIT']" />
                    </section>
                    <section class="flex flex-wrap items-center gap-4 border-t border-[#E6EAEE] py-5">
                        <div class="w-full font-bold">Logo / Kop Surat</div>
                        <div class="flex size-[88px] items-center justify-center overflow-hidden rounded-lg border border-dashed border-[#BCC6CF]">
                            @if ($puskesmas->logo)
                                <img class="max-h-full max-w-full object-contain" src="{{ route('konfigurasi.logo') }}?v={{ $puskesmas->updated_at?->timestamp }}" alt="Logo puskesmas">
                            @else
                                <span class="muted text-xs">Belum ada</span>
                            @endif
                        </div>
                        <label class="flex flex-col gap-1">
                            <span class="muted text-[13px]">PNG, JPEG, atau WebP, maksimal 1 MB</span>
                            <input type="file" name="logo" accept="image/png,image/jpeg,image/webp">
                        </label>
                        @if ($puskesmas->logo)
                            <x-button type="submit" variant="danger" class="sm" form="hapus-logo">Hapus logo</x-button>
                        @endif
                    </section>
                    <div class="border-t border-[#E6EAEE] py-4">
                        <x-button type="submit" variant="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan</x-button>
                    </div>
                </form>
                <form id="hapus-logo" method="POST" action="{{ route('konfigurasi.logo') }}">
                    @csrf
                    @method('DELETE')
                </form>
            </div>
        </main>
</x-layouts.pengaturan>
