<x-layouts.app title="Layar Antrean">
    <x-nav judul="Layar Antrean" />
    <main class="mx-auto flex max-w-[760px] flex-col gap-3 px-6 py-6">
        <x-pesan />
        <div class="sheet flex flex-col gap-3 p-6">
            <div>Buka tautan ini di TV ruang tunggu, lalu klik <b>Aktifkan Suara</b> satu kali. Tidak perlu login. Saat dipanggil, nomor antrean dan nama pasien tampil, jadi jangan bagikan tautan ini ke luar puskesmas.</div>
            <input class="inp" readonly value="{{ $tautan }}" aria-label="Tautan layar antrean" onfocus="this.select()">
            <div class="flex gap-2">
                <a class="btn p" href="{{ $tautan }}" target="_blank" rel="noopener"><i class="fa-solid fa-tv" aria-hidden="true"></i> Buka layar</a>
                <form method="POST" action="{{ route('layar.ganti') }}" onsubmit="return confirm('Tautan lama akan berhenti berfungsi. Lanjutkan?')">
                    @csrf
                    <x-button type="submit">Buat tautan baru</x-button>
                </form>
            </div>
        </div>
        <form method="POST" action="{{ route('layar.suara') }}" class="sheet flex flex-col items-start gap-3 p-6">
            @csrf
            @method('PUT')
            <fieldset class="m-0 flex flex-col gap-2 border-0 p-0">
                <legend class="mb-2 p-0 text-[18px] font-bold">Suara Panggilan</legend>
                @foreach (\App\Models\Puskesmas::SUARA_PANGGILAN as $nilai => $label)
                    <label class="flex cursor-pointer items-center gap-2"><input type="radio" name="suara_panggilan" value="{{ $nilai }}" @checked($suara === $nilai)> {{ $label }}</label>
                @endforeach
            </fieldset>
            @error('suara_panggilan')<div class="alert r" role="alert">{{ $message }}</div>@enderror
            <div class="muted text-[13px]">Display mengikuti perubahan dalam beberapa detik. Komputer pemanggil perlu memuat ulang halaman antreannya.</div>
            <button type="submit" class="btn p">Simpan</button>
        </form>
        <div class="sheet flex flex-col gap-3 p-6">
            <h2 class="m-0 text-[18px]">Anjungan Mandiri</h2>
            <div>Buka di komputer atau tablet di lobi puskesmas. Pasien lama memasukkan NIK atau nomor BPJS untuk check-in atau mengambil nomor antrean.</div>
            <input class="inp" readonly value="{{ $anjungan }}" aria-label="Tautan anjungan mandiri" onfocus="this.select()">
            <div class="flex flex-wrap gap-2">
                <a class="btn p" href="{{ $anjungan }}" target="_blank" rel="noopener"><i class="fa-solid fa-hand-pointer" aria-hidden="true"></i> Buka anjungan</a>
                <form method="POST" action="{{ route('anjungan.ganti') }}" onsubmit="return confirm('Tautan anjungan lama akan berhenti berfungsi. Lanjutkan?')">
                    @csrf
                    <x-button type="submit">Buat tautan baru</x-button>
                </form>
            </div>
        </div>
    </main>
</x-layouts.app>
