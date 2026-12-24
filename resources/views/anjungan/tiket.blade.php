<x-layouts.anjungan :puskesmas="$puskesmas" class="items-center">
    <div x-data="diam(@js(route('anjungan', $token)), 30)"></div>
    <div x-data="cetakOtomatis(@js((bool) session('cetak')))"></div>
    <div class="struk flex w-full max-w-[420px] flex-col gap-4 print:w-[72mm] print:gap-0">
        @foreach ($antrean as $k)
            <div class="tkt break-after-page last:break-after-auto print:border-0 print:p-0">
                <div class="text-[15px] font-bold">{{ $puskesmas->nama }}</div>
                <div class="muted mt-2 uppercase">Nomor Antrean</div>
                <div class="text-[clamp(52px,18vw,80px)] leading-none font-bold text-utama print:text-[56px] print:text-black">{{ $k->no_antrean }}</div>
                <div class="mt-2 text-[20px] font-bold">{{ $k->poli->nama }}</div>
                <div class="mt-1">{{ $nama }} · {{ $k->jaminan }}</div>
                <div class="mt-1">{{ $didepan[$k->id] }} antrean di depan</div>
                <div class="muted mt-2 text-[12px]">{{ $k->registrasi->no_registrasi }} · {{ $sekarang->format('d-m-Y H:i') }}</div>
                <div class="muted text-[12px]">Harap menunggu nomor Anda dipanggil.</div>
            </div>
        @endforeach
    </div>
    <div class="flex w-full max-w-[420px] flex-wrap gap-2 print:hidden">
        <button type="button" class="btn p flex-1 justify-center" onclick="window.print()"><i class="fa-solid fa-print" aria-hidden="true"></i> Cetak Nomor</button>
        <a class="btn flex-1 justify-center" href="{{ route('anjungan', $token) }}">Selesai</a>
    </div>
</x-layouts.anjungan>
