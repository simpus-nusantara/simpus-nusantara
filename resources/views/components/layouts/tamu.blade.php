@props(['title'])
<x-layouts.app :title="$title">
    <div class="flex min-h-screen">
        <div class="lg-brand max-md:!hidden" role="img" aria-label="SIMPUS Nusantara: aplikasi SIMPUS open source, sistem informasi puskesmas terpadu untuk Indonesia sehat"></div>
        <main class="flex flex-1 items-center justify-center bg-white px-6 py-8">
            <div class="flex w-full max-w-[420px] flex-col gap-4">
                <img class="mx-auto mb-2 h-20 w-auto" src="{{ asset('img/logo-simpus.png') }}" alt="SIMPUS Nusantara">
                {{ $slot }}
            </div>
        </main>
    </div>
</x-layouts.app>
