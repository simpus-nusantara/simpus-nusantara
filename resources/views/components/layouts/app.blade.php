@props(['title' => 'SIMPUS Nusantara'])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    {{ $slot }}
    {{-- Halaman publik (anjungan, layar TV, login) tidak berfooter; beranda menaruh footernya sendiri. --}}
    @auth
        @unless (request()->routeIs('beranda', 'layar', 'anjungan*'))
            <x-footer />
        @endunless
    @endauth
</body>
</html>
