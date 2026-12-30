@props(['judul' => ''])
@php($user = auth()->user())
<nav class="nav">
    <a class="ic" href="{{ route('beranda') }}" aria-label="Menu aplikasi">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
    </a>
    <span class="app">{{ $judul }}</span>
    <div class="ms">{{ $slot }}</div>
    <span class="co">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" aria-hidden="true"><path d="M3 21V8l9-5 9 5v13"/><path d="M9 21v-6h6v6"/></svg>
        {{ $user->puskesmas->nama }}
    </span>
    <span class="ic" aria-label="Notifikasi">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10 21h4"/></svg>
    </span>
    <div class="um" tabindex="0">
        <span class="av" aria-label="Menu pengguna">{{ $user->inisial() }}</span>
        <div class="umm">
            <div class="who"><b>{{ $user->nama }}</b><span>{{ $user->peran->label() }} · {{ $user->puskesmas->nama }}</span></div>
            @can('profil-dokter')
                <a href="{{ route('profil-dokter') }}"><i class="fa-solid fa-user-doctor" aria-hidden="true"></i> Profil Dokter</a>
            @endcan
            <a href="{{ route('profil') }}"><i class="fa-solid fa-user-pen" aria-hidden="true"></i> Profil Saya</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn d w-full justify-center"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Keluar</button>
            </form>
        </div>
    </div>
</nav>
