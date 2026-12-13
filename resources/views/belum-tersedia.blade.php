<x-layouts.app :title="$modul->label()">
    <x-nav :judul="$modul->label()" />
    <main class="p-6">
        <div class="alert b">Modul {{ $modul->label() }} belum dibuat.</div>
    </main>
</x-layouts.app>
