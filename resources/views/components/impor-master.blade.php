@props(['slug', 'entitas'])
<div x-data="{ buka: false }" @impor-master.window="buka = true">
    @if (session('galat_impor'))
        <div class="alert o mx-6 my-3" role="alert">
            <ul class="m-0 list-disc pl-5">
                @foreach (session('galat_impor') as $g)<li>{{ $g }}</li>@endforeach
            </ul>
        </div>
    @endif
    <div class="ov !fixed z-50" x-show="buka" x-cloak @keydown.escape.window="buka = false">
        <div class="mod !max-w-[520px]" role="dialog" aria-modal="true" aria-label="Import {{ $entitas }} dari Excel">
            <div class="mh"><span>Import {{ $entitas }} dari Excel</span><x-button class="sm" @click="buka = false" aria-label="Tutup">&times;</x-button></div>
            <form method="POST" action="{{ route('master.'.$slug.'.impor') }}" enctype="multipart/form-data">
                @csrf
                <div class="mb !flex-col gap-3">
                    <p class="m-0">Unggah berkas <b>.xlsx</b> sesuai templat. Baris yang tidak valid atau kodenya sudah ada dilewati, sisanya tetap diimpor. Berkas hasil <b>Export Excel</b> juga bisa dipakai. Maksimal 2.000 baris.</p>
                    <a class="lk" href="{{ route('master.'.$slug.'.templat') }}"><i class="fa-solid fa-file-arrow-down" aria-hidden="true"></i> Unduh templat import</a>
                    <input class="inp" type="file" name="berkas" accept=".xlsx" required aria-label="Berkas Excel">
                </div>
                <div class="mf justify-end">
                    <x-button @click="buka = false">Batal</x-button>
                    <x-button type="submit" variant="primary"><i class="fa-solid fa-file-arrow-up" aria-hidden="true"></i> Import</x-button>
                </div>
            </form>
        </div>
    </div>
</div>
