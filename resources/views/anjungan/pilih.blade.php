<x-layouts.anjungan :puskesmas="$puskesmas">
    <div x-data="diam(@js(route('anjungan', $token)), 90)"></div>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="text-[20px]">Halo, <b>{{ $nama }}</b></div>
        <a class="btn" href="{{ route('anjungan', $token) }}">Bukan saya / Batal</a>
    </div>
    @if ($errors->any())<div class="alert r" role="alert">{{ $errors->first() }}</div>@endif

    @if ($online->isNotEmpty())
        <form method="POST" action="{{ route('anjungan.checkin', $token) }}" class="sheet flex flex-col gap-3 p-5">
            @csrf
            <div class="font-bold">Anda punya antrean online hari ini</div>
            @foreach ($online as $k)
                <div>{{ $k->poli->nama }} — <b>{{ $k->no_antrean }}</b></div>
            @endforeach
            <button type="submit" class="btn p !min-h-14 justify-center !text-[18px]">Check-in &amp; Cetak Nomor</button>
        </form>
    @endif

    @if ($aktif->isNotEmpty())
        <form method="POST" action="{{ route('anjungan.cetak-ulang', $token) }}" class="sheet flex flex-wrap items-center justify-between gap-3 p-5">
            @csrf
            <div>Nomor antrean Anda hari ini: <b>{{ $aktif->map(fn ($k) => $k->no_antrean.' ('.$k->poli->nama.')')->implode(', ') }}</b></div>
            <button type="submit" class="btn"><i class="fa-solid fa-print" aria-hidden="true"></i> Cetak Ulang</button>
        </form>
    @endif

    <form method="POST" action="{{ route('anjungan.ambil', $token) }}" class="flex flex-col gap-4" x-data="{ kirim: false }" @submit="kirim = true">
        @csrf
        <fieldset class="sheet m-0 flex flex-wrap items-center gap-2 p-4">
            <legend class="sr-only">Penjamin</legend>
            <span class="mr-2 font-bold">Penjamin</span>
            @foreach ($bisaBpjs ? ['Umum', 'BPJS'] : ['Umum'] as $j)
                <label class="chip btn"><input type="radio" class="sr-only" name="jaminan" value="{{ $j }}" @checked(old('jaminan', $bisaBpjs ? $jaminan : 'Umum') === $j)> {{ $j }}</label>
            @endforeach
        </fieldset>
        <div class="text-[18px] font-bold">Pilih Poli Tujuan</div>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($poli as $p)
                <button type="submit" name="poli_id" value="{{ $p['id'] }}" @disabled(! $p['buka']) :class="kirim && 'pointer-events-none opacity-60'"
                        class="flex min-h-28 cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border-2 border-utama bg-white p-4 text-center font-sans text-[18px] font-bold text-utama-tua hover:bg-[#EAF5EE] disabled:cursor-not-allowed disabled:border-[#D9DFE5] disabled:bg-[#EEF0F2] disabled:text-[#6B7280]">
                    {{ $p['nama'] }}
                    @if ($p['keterangan'])<span class="text-[13px] font-normal">{{ $p['keterangan'] }}</span>@endif
                </button>
            @empty
                <div class="muted">Belum ada poli. Silakan ke loket.</div>
            @endforelse
        </div>
    </form>
</x-layouts.anjungan>
