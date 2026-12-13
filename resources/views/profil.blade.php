<x-layouts.app title="Profil Saya">
    <x-nav judul="Profil Saya" />
    <div class="cp">
        <span class="crumb">Akun / <b>Profil Saya</b></span>
    </div>
    <main class="flex flex-col gap-4 px-6 py-5">
        <x-pesan />
        <div class="flex flex-wrap items-start gap-5">
            <section class="sheet flex w-full flex-col items-center gap-2 p-6 text-center md:w-[300px]">
                <span class="av !size-[72px] !text-2xl">{{ $user->inisial() }}</span>
                <h1 class="m-0 text-[20px] font-bold">{{ $user->nama }}</h1>
                <span class="badge b-b">{{ $user->peran->label() }}</span>
                <div class="muted text-[13px]">{{ $user->puskesmas->nama }}</div>
                <div class="muted text-[13px]">Username: <b class="text-[#1F2933]">{{ $user->username }}</b></div>
            </section>
            <form method="POST" action="{{ route('profil.update') }}" class="sheet flex min-w-0 flex-1 flex-col gap-4 p-6" x-data="{ lihat: false }">
                @csrf
                @method('PUT')
                <h2 class="m-0 text-[18px]">Ubah Email &amp; Password</h2>
                <label>
                    <div class="lbl">Email <span class="text-[#B42318]">*</span></div>
                    <input @class(['inp', 'bad' => $errors->has('email')]) type="email" name="email" value="{{ old('email', $user->email) }}" autocomplete="email" required>
                    @error('email')<div class="mt-1 text-[12px] text-red-700">{{ $message }}</div>@enderror
                </label>
                <div class="grid gap-4 md:grid-cols-2">
                    <label>
                        <div class="lbl">Password Baru</div>
                        <input @class(['inp', 'bad' => $errors->has('password')]) :type="lihat ? 'text' : 'password'" name="password" autocomplete="new-password" placeholder="kosongkan bila tidak diubah (min. 8 karakter)">
                        @error('password')<div class="mt-1 text-[12px] text-red-700">{{ $message }}</div>@enderror
                    </label>
                    <label>
                        <div class="lbl">Konfirmasi Password Baru</div>
                        <input class="inp" :type="lihat ? 'text' : 'password'" name="password_confirmation" autocomplete="new-password">
                    </label>
                </div>
                <label class="flex items-center gap-2 text-[13px]"><input type="checkbox" x-model="lihat"> Tampilkan password</label>
                <div class="border-t border-[#E3E8EE] pt-4">
                    <label>
                        <div class="lbl">Password Saat Ini <span class="text-[#B42318]">*</span></div>
                        <input @class(['inp max-w-[420px]', 'bad' => $errors->has('password_lama')]) type="password" name="password_lama" autocomplete="current-password" placeholder="diperlukan untuk menyimpan perubahan" required>
                        @error('password_lama')<div class="mt-1 text-[12px] text-red-700">{{ $message }}</div>@enderror
                    </label>
                </div>
                <div class="flex justify-end gap-2">
                    <a class="btn" href="{{ route('beranda') }}"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Batal</a>
                    <x-button type="submit" variant="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Perubahan</x-button>
                </div>
            </form>
        </div>
    </main>
</x-layouts.app>
