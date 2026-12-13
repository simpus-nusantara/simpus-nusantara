<x-layouts.pendaftaran title="Registrasi {{ $r->no_registrasi }}">
    <div class="cp print:hidden"><span class="crumb"><a href="{{ route('modul.pendaftaran') }}">Kunjungan Hari Ini</a> / <b>Pendaftaran Kunjungan</b></span></div>
    <main class="mx-auto flex max-w-[720px] flex-col gap-4 px-6 py-5">
        <div class="tkt">
            <div class="muted uppercase">Nomor Registrasi</div>
            <div class="text-[clamp(28px,8vw,44px)] leading-none font-bold break-all text-utama">{{ $r->no_registrasi }}</div>
            <div class="mt-2 text-[22px] font-bold">{{ $r->pasien->nama }}</div>
            <div class="muted mt-1">No. RM {{ $r->pasien->no_rm }} · {{ $r->jaminan }} · {{ $r->tanggal->format('d-m-Y') }}</div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($r->antrean as $k)
                <div class="tkt">
                    <div class="muted uppercase">{{ $k->poli->nama }}</div>
                    <div class="text-[clamp(48px,16vw,80px)] leading-none font-bold break-all text-utama">{{ $k->no_antrean }}</div>
                    <div class="muted mt-1">{{ $k->nakes?->nama ?? 'Dokter belum ditentukan' }} · {{ $didepan[$k->id] }} antrean di depan</div>
                    <div class="mt-1 text-[13px]">{{ $k->keluhan }}</div>
                </div>
            @endforeach
        </div>
        <div class="flex flex-wrap gap-2 print:hidden">
            <button type="button" class="btn p" onclick="window.print()">Cetak Nomor Antrean</button>
            <a class="btn" href="{{ route('kunjungan.daftar') }}">Daftarkan Pasien Lain</a>
            <a class="btn" href="{{ route('modul.pendaftaran') }}">Lihat Daftar Kunjungan</a>
        </div>
    </main>
    <x-notifikasi />
</x-layouts.pendaftaran>
