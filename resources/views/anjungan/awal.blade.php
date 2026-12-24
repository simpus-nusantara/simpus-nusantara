<x-layouts.anjungan :puskesmas="$puskesmas">
    {{-- Dimuat ulang berkala agar token formulir tidak kedaluwarsa. --}}
    <div x-data="diam(@js(route('anjungan', $token)), 900)"></div>
    <form method="POST" action="{{ route('anjungan.cek', $token) }}" class="sheet mx-auto flex w-full max-w-[520px] flex-col gap-4 p-5 sm:p-8" x-data="papanAngka" autocomplete="off">
        @csrf
        <label for="nomor" class="text-center text-[18px] font-bold">Masukkan NIK atau Nomor Kartu BPJS</label>
        <input id="nomor" name="nomor" class="inp !h-16 text-center font-mono !text-[clamp(20px,6vw,30px)] tracking-wider" x-model="nomor" inputmode="numeric" maxlength="19" required autofocus>
        @error('nomor')<div class="alert r" role="alert">{{ $message }}</div>@enderror
        {{-- Papan angka untuk layar sentuh; di ponsel dipakai papan ketik bawaan. --}}
        <div class="hidden grid-cols-3 gap-2 md:grid">
            @foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9'] as $angka)
                <button type="button" class="btn !min-h-16 justify-center !text-[24px]" @click="tekan('{{ $angka }}')">{{ $angka }}</button>
            @endforeach
            <button type="button" class="btn !min-h-16 justify-center" @click="nomor = ''">Kosongkan</button>
            <button type="button" class="btn !min-h-16 justify-center !text-[24px]" @click="tekan('0')">0</button>
            <button type="button" class="btn !min-h-16 justify-center" @click="hapus()" aria-label="Hapus satu angka"><i class="fa-solid fa-delete-left" aria-hidden="true"></i></button>
        </div>
        <button type="submit" class="btn p !min-h-14 justify-center !text-[18px]">Lanjutkan</button>
        <p class="muted m-0 text-center">Pasien baru, silakan mendaftar di loket.</p>
    </form>
</x-layouts.anjungan>
