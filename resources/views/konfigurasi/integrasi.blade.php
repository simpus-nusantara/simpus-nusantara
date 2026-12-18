<x-layouts.pengaturan :title="$spec['judul']">
    <main class="flex min-w-0 flex-1 flex-col gap-[18px] px-6 py-5">
        <x-pesan />
        <form id="simpan" method="POST" action="{{ route('integrasi.update', $jenis) }}" autocomplete="off">
            @csrf
            @method('PUT')
            <div class="sheet px-6 pt-2 pb-5">
                @if ($jenis === 'bpjs')
                    @foreach (['Status & Environment' => ['status', 'environment'], 'Kode PPK & Const ID' => ['kode_ppk', 'const_id'], 'User Key' => ['user_key_pcare', 'user_key_antrol']] as $label => $isian)
                        <x-baris-isian :label="$label" class="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3">
                            @foreach ($isian as $nama)
                                <x-isian-integrasi :nama="$nama" :jenis="$jenis" :integrasi="$integrasi" :sub="true" />
                            @endforeach
                        </x-baris-isian>
                    @endforeach
                    <x-baris-isian label="Secret key">
                        <x-isian-integrasi nama="secret_key" :jenis="$jenis" :integrasi="$integrasi" />
                        <div class="muted mt-0.5 text-[12.5px]">Secret key berlaku untuk PCare &amp; Antrol FKTP (cukup diisi sekali) dan diganti setiap 3 bulan.</div>
                    </x-baris-isian>
                    <div class="grid gap-x-6 py-2.5 md:grid-cols-[minmax(160px,240px)_minmax(0,1fr)]">
                        <div class="alert o justify-start md:col-start-2"><span><b>Perhatian:</b> Gunakan akun PCare dengan role admin agar semua fitur bisa digunakan.</span></div>
                    </div>
                    <x-baris-isian label="Akun PCare" class="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3">
                        <x-isian-integrasi nama="username_pcare" :jenis="$jenis" :integrasi="$integrasi" :sub="true" />
                        <x-isian-integrasi nama="password_pcare" :jenis="$jenis" :integrasi="$integrasi" :sub="true" />
                    </x-baris-isian>
                    <x-baris-isian label="Mobile JKN" class="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3">
                        <x-isian-integrasi nama="mjkn_username" :jenis="$jenis" :integrasi="$integrasi" :sub="true" />
                        <x-isian-integrasi nama="mjkn_password" :jenis="$jenis" :integrasi="$integrasi" :sub="true" />
                    </x-baris-isian>
                @else
                    @foreach (['status' => $spec['status'], 'environment' => 'Environment', 'organization_id' => 'Organization ID', 'client_id' => 'Client ID', 'secret_key' => 'Secret key'] as $nama => $label)
                        <x-baris-isian :label="$label">
                            <x-isian-integrasi :nama="$nama" :jenis="$jenis" :integrasi="$integrasi" />
                        </x-baris-isian>
                    @endforeach
                @endif
                @if ($integrasi->exists)
                    <div class="muted mt-3 text-[12.5px]">Terakhir diubah: {{ $integrasi->updated_at->timezone(auth()->user()->puskesmas->zona_waktu)->format('d-m-Y H:i') }}</div>
                @endif
            </div>
        </form>
        <div class="flex flex-col gap-[18px]" x-data="ujiKoneksi(@js(route('integrasi.uji', $jenis)))">
            <div class="flex flex-wrap items-center justify-start gap-2.5">
                @if ($jenis === 'satusehat')
                    <a href="{{ route('satusehat.index') }}" class="btn ml-auto order-last"><i class="fa-solid fa-chart-column mr-1.5" aria-hidden="true"></i> Lihat Ringkasan Transaksi FHIR</a>
                @endif
                <x-button type="submit" variant="primary" form="simpan"><i class="fa-solid fa-floppy-disk mr-1.5" aria-hidden="true"></i> Simpan Pengaturan</x-button>
                <x-button @click="uji()" x-bind:disabled="muat"><i class="fa-solid fa-plug mr-1.5" aria-hidden="true"></i> Uji Koneksi {{ $spec['nama'] }}</x-button>
            </div>

            <div class="ov !fixed z-50 !pt-[120px]" x-show="buka" x-cloak @keydown.escape.window="buka = false" @click.self="buka = muat">
                <div class="mod !max-w-[560px]" role="dialog" aria-modal="true" aria-label="Uji Koneksi {{ $spec['nama'] }}">
                    <div class="mh"><span x-text="judul || 'Uji Koneksi {{ $spec['nama'] }}'"></span><button type="button" class="btn sm" aria-label="Tutup" @click="buka = false">&times;</button></div>
                    <div class="mb !flex-col !flex-nowrap" aria-live="polite">
                        <div class="flex w-full flex-col items-center gap-4 py-8" x-show="muat">
                            <div class="relative flex size-28 items-center justify-center">
                                <span class="absolute inset-0 rounded-full border-4 border-solid border-[#E6EAEE] border-t-utama motion-safe:animate-spin" aria-hidden="true"></span>
                                <img class="size-16 object-contain motion-safe:animate-pulse" src="{{ asset($jenis === 'bpjs' ? 'img/bpjs.png' : 'img/satusehat.png') }}" alt="Logo {{ $spec['nama'] }}">
                            </div>
                            <div class="text-[15px] font-semibold motion-safe:animate-pulse">Sedang Melakukan Uji Coba ...</div>
                        </div>
                        <div class="alert r justify-start" role="alert" x-show="galat" x-text="galat"></div>
                        <div class="flex items-center justify-between gap-2" x-show="langkah.length">
                            <span class="muted text-[13px]">Status keseluruhan</span>
                            <span class="badge" :class="semua() ? 'b-g' : 'b-o'" x-text="semua() ? '✓ Terhubung' : 'Periksa Kredensial / Koneksi'"></span>
                        </div>
                        <template x-for="l in langkah" :key="l.nama">
                            <div class="flex items-start gap-2.5 rounded-lg border border-[#E6EAEE] bg-[#F8F9FA] px-3 py-2.5 text-[13.5px]">
                                <span class="badge min-w-[74px] shrink-0 text-center" :class="l.ok ? 'b-g' : 'b-r'" x-text="l.ok ? `OK (${l.kode})` : (l.kode ? `Err ${l.kode}` : 'Gagal')"></span>
                                <div class="min-w-0 flex-1">
                                    <div><b x-text="l.nama"></b> <span class="muted text-[12px]" x-text="`(${l.ms} ms)`"></span></div>
                                    <div class="muted mt-0.5 break-words" x-text="l.pesan"></div>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="mf justify-end">
                        <button type="button" class="btn" @click="uji()" :disabled="muat">Uji Ulang</button>
                        <button type="button" class="btn p" @click="buka = false">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <x-notifikasi />
</x-layouts.pengaturan>
