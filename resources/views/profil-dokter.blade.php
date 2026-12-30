@php
    $isian = [
        'nama' => ['Nama Lengkap & Gelar', 'text', 'md:col-span-2'],
        'nik' => ['NIK', 'text', ''],
        'str' => ['No. STR', 'text', ''],
        'str_exp' => ['Masa Berlaku STR', 'date', ''],
        'sip' => ['No. SIP', 'text', ''],
        'sip_mulai' => ['Tanggal Mulai SIP', 'date', ''],
        'sip_akhir' => ['Tanggal Berakhir SIP', 'date', ''],
        'icare_username' => ['Username i-Care', 'text', ''],
    ];
    $tanda = \App\Models\Integrasi::MASK;
    $sandi = $nakes?->getRawOriginal('icare_password') !== null ? $tanda : '';
@endphp
<x-layouts.app title="Profil Dokter">
    <x-nav judul="Profil Dokter" />
    <div class="cp">
        <span class="crumb">Akun / <b>Profil Dokter</b></span>
    </div>
    <main class="flex flex-col gap-4 px-6 py-5">
        <x-pesan />
        <div class="flex flex-wrap items-start gap-5">
            <section class="sheet flex w-full flex-col items-center gap-2 p-6 text-center md:w-[300px]">
                <span class="av !size-[72px] !text-2xl">{{ $user->inisial() }}</span>
                <h1 class="m-0 text-[20px] font-bold">{{ $nakes?->nama ?? $user->nama }}</h1>
                <span class="badge b-b">{{ $nakes?->getAttribute('profesi') ?? $user->peran->label() }}</span>
                <div class="muted text-[13px]">{{ $user->puskesmas->nama }}</div>
                @if ($nakes)
                    <div class="muted text-[13px]">Kode BPJS: <b class="text-[#1F2933]">{{ $nakes->kode_bpjs ?: '—' }}</b></div>
                @endif
                <div class="muted text-[13px]">Akun: <b class="text-[#1F2933]">{{ $user->email }}</b></div>
            </section>
        @if (! $nakes)
            <div class="alert o min-w-0 flex-1">Akun Anda belum ditautkan ke data Tenaga Kesehatan. Minta Admin Puskesmas mengisi email <b>{{ $user->email }}</b> pada data Anda di Konfigurasi → Tenaga Kesehatan.</div>
        @else
            <form method="POST" action="{{ route('profil-dokter.update') }}" class="sheet flex min-w-0 flex-1 flex-col gap-4 p-6">
                @csrf
                @method('PUT')
                <h2 class="m-0 text-[18px]">Ubah Data Dokter</h2>
                <div class="muted text-[13px]">Profesi dan Kode BPJS diubah oleh Admin.</div>
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach ($isian as $nama => [$label, $jenis, $lebar])
                        <label class="{{ $lebar }}">
                            <div class="lbl">{{ $label }}@if ($nama === 'nama') <span class="text-[#B42318]">*</span>@endif</div>
                            <input @class(['inp', 'bad' => $errors->has($nama)]) type="{{ $jenis }}" name="{{ $nama }}" value="{{ old($nama, $nakes->getAttribute($nama)) }}" autocomplete="off">
                            @error($nama)<div class="mt-1 text-[12px] text-red-700">{{ $message }}</div>@enderror
                        </label>
                    @endforeach
                    <div x-data="{ vals: { icare_password: @js($sandi) }, modal: { id: 'saya', vals: { icare_password: @js($sandi) } } }">
                        <div class="lbl">Password i-Care</div>
                        <div class="relative" x-data="sandi('icare_password', @js(route('profil-dokter.sandi')), @js($tanda))">
                            <input class="inp !pr-11" :type="tampak ? 'text' : 'password'" name="icare_password" x-model="vals.icare_password" @focus="kosongkan()" @blur="pulihkan()" aria-label="Password i-Care" autocomplete="new-password">
                            <button type="button" class="absolute top-1/2 right-2 -translate-y-1/2 cursor-pointer border-0 bg-white px-2 py-1.5 text-utama" @click="lihat()" :aria-label="tampak ? 'Sembunyikan password' : 'Tampilkan password'">
                                <i class="fa-solid" :class="tampak ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <a class="btn" href="{{ route('beranda') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal</a>
                    <x-button type="submit" variant="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Perubahan</x-button>
                </div>
            </form>
        @endif
        </div>
    </main>
</x-layouts.app>
