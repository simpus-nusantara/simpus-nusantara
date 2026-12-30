@props(['kunjungan', 'tujuan'])
<div {{ $attributes }} x-data="kunjunganDaftar(@js(auth()->user()->puskesmas->suaraDiPetugas()))">
    <button type="button" class="btn" :disabled="memanggil"
        @click="panggil(@js($kunjungan->id), @js(route('antrean.panggil', $kunjungan->id)), @js($kunjungan->no_antrean), @js($tujuan), @js($kunjungan->pasien->nama))">
        <i class="fa-solid fa-volume-high" aria-hidden="true"></i> Panggil Pasien
    </button>
</div>
