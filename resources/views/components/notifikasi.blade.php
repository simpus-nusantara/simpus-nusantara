@if (session('dialog'))
    <div class="ov !fixed z-50" x-data="{ buka: true }" x-show="buka">
        <div class="mod !max-w-[480px]" role="alertdialog" aria-modal="true">
            <div class="mh">Password sementara</div>
            <div class="mb !flex-col">
                <div>{{ session('status') }}</div>
                <div class="alert o">Catat dan sampaikan langsung ke pengguna.</div>
            </div>
            <div class="mf justify-end"><x-button variant="primary" @click="buka = false">Tutup</x-button></div>
        </div>
    </div>
@elseif (session('status') || session('galat'))
    <div @class(['toast !fixed', 'err' => session('galat')]) role="status" x-data="{ buka: true }" x-show="buka" x-init="setTimeout(() => buka = false, 3400)">
        {{ session('galat') ?? session('status') }}
    </div>
@endif
