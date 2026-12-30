<x-layouts.pengaturan title="Pengaturan Dokumen">
    <div class="flex min-w-0 flex-1 flex-col gap-4 p-6">
        <x-pesan />
        <form method="POST" action="{{ route('dokumen.update') }}" class="sheet flex flex-col gap-3 p-6"
              x-data="editorKop(@js(route('dokumen.unggah')))">
            @csrf
            @method('PUT')
            <h2 class="m-0 text-[18px]">Kop Surat</h2>
            <div class="muted text-[13px]">Dipakai di bagian atas surat, misalnya surat sakit. Sisipkan gambar (PNG atau JPG, maksimal 2 MB) lewat tombol gambar, lalu atur ukuran dan posisinya. Tombol <b>Sumber</b> membuka HTML untuk diedit langsung.</div>
            <textarea class="inp min-h-[240px]" name="kop_surat" x-ref="isi" aria-label="Isi kop surat">{{ old('kop_surat', $puskesmas->kop_surat) }}</textarea>
            @error('kop_surat')<div class="text-[12px] text-red-700">{{ $message }}</div>@enderror
            <div class="flex justify-end">
                <x-button type="submit" variant="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Kop Surat</x-button>
            </div>
        </form>
        <section class="sheet p-6">
            <h2 class="mt-0 text-[18px]">Pratinjau Kop Tersimpan</h2>
            @if ($puskesmas->kop_surat)
                <x-kop-surat :puskesmas="$puskesmas" class="mx-auto max-w-[794px] border-b-4 border-double border-[#111] pb-2 text-black" />
            @else
                <div class="muted">Belum ada kop surat.</div>
            @endif
        </section>
    </div>
</x-layouts.pengaturan>
