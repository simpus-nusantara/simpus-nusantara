@php
    $TH = 'border-r border-[#E1E5EA] px-3 py-2 font-semibold last:border-r-0';
    $TD = 'border-r border-[#E1E5EA] px-3 py-2 last:border-r-0';
    $tanda = ['H' => 'b-r', 'L' => 'b-b', 'A' => 'b-o'];
@endphp
<x-layouts.lab title="Hasil Lab — {{ $pasien->nama }}">
    <div class="cp">
        <span class="crumb"><a href="{{ route('modul.lab') }}">Permintaan Lab</a> / <b>{{ $lab->no_antrean }} · {{ $pasien->nama }}</b></span>
    </div>
    <form method="POST" action="{{ route('lab.hasil.simpan', $lab->id) }}" class="m-6 flex flex-col gap-4">
        @csrf
        @method('PUT')
        <x-pesan />

        <section class="overflow-hidden rounded-lg border border-[#518BB8] bg-white">
            <h2 class="m-0 flex items-center gap-2 bg-[#518BB8] px-5 py-3 text-[18px] font-semibold text-white"><i class="fa-solid fa-user" aria-hidden="true"></i> Pasien</h2>
            <div class="grid gap-x-6 gap-y-1 p-5 text-[14px] md:grid-cols-2">
                <div><span class="muted">Nama / No. RM:</span> <b>{{ $pasien->nama }}</b> / <b>{{ $pasien->no_rm }}</b></div>
                <div><span class="muted">No. Registrasi / Antrean Lab:</span> {{ $kunjungan->registrasi->no_registrasi }} / <b>{{ $lab->no_antrean }}</b> <span class="badge {{ $lab->tahap === \App\Enums\TahapKunjungan::Selesai ? 'b-g' : 'b-o' }}">{{ $lab->tahap->label() }}</span></div>
                <div><span class="muted">Umur / JK:</span> {{ $pasien->tgl_lahir->age }} th / {{ $pasien->jk === 'P' ? 'Perempuan' : 'Laki-laki' }}</div>
                <div><span class="muted">Poli Asal / Dokter Pengorder:</span> {{ $kunjungan->poli->nama }} / {{ collect($tes)->first()['dokter'] ?? ($kunjungan->nakes?->nama ?? '—') }}</div>
            </div>
        </section>

        <div class="rounded-lg border border-[#518BB8] bg-[#EEF4F9] px-5 py-3 text-[14px]">
            <b>Permintaan #{{ $nomor }}</b> · {{ count($tes) }} pemeriksaan
            @php($pertama = collect($tes)->first() ?? [])
            <span class="muted">· Dokter pengorder:</span> <b>{{ $pertama['dokter'] ?? ($kunjungan->nakes?->nama ?? '—') }}</b>
            @if (! empty($pertama['waktu_order']))<span class="muted">· {{ $pertama['waktu_order'] }}</span>@endif
            @if ($petugas = collect($tes)->pluck('petugas')->filter()->unique()->implode(', '))<span class="muted">· Petugas lab:</span> <b>{{ $petugas }}</b>@endif
        </div>

        @foreach ($tes as $i => $t)
            <section class="rounded-lg border border-[#D9DFE5] bg-white">
                <div class="flex items-center justify-between gap-3 border-l-4 border-[#15803D] bg-[#F7F8FB] px-5 py-2">
                    <h2 class="m-0 text-[16px] font-bold uppercase">{{ $t['nama'] }}</h2>
                    <span class="flex items-center gap-2">@if (! empty($t['petugas']))<span class="muted text-[13px]">Diisi oleh {{ $t['petugas'] }}{{ ! empty($t['waktu_hasil']) ? ' · '.$t['waktu_hasil'] : '' }}</span>@endif<span class="badge {{ ($t['status'] ?? '') === 'Selesai' ? 'b-g' : 'b-o' }}">{{ $t['status'] ?? 'Menunggu' }}</span></span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-[14px]">
                        <thead>
                            <tr class="border-y border-[#D9DFE5] bg-[#F8F9FA] text-left text-[13px] uppercase">
                                <th class="{{ $TH }}" style="width:56px">No</th>
                                <th class="{{ $TH }}">Parameter</th>
                                <th class="{{ $TH }}" style="width:220px">Hasil</th>
                                <th class="{{ $TH }}">Satuan</th>
                                <th class="{{ $TH }}">Nilai Normal</th>
                                <th class="{{ $TH }}">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($t['parameter'] as $j => $p)
                                <tr class="border-t border-[#EDF0F2]">
                                    <td class="{{ $TD }}">{{ $j + 1 }}</td>
                                    <td class="{{ $TD }} font-bold">{{ $p['nama'] }}</td>
                                    <td class="{{ $TD }}"><input class="inp" name="hasil[{{ $i }}][{{ $j }}]" value="{{ old("hasil.$i.$j", $p['hasil']) }}" maxlength="100" aria-label="Hasil {{ $p['nama'] }}"></td>
                                    <td class="{{ $TD }}">{{ $p['satuan'] ?: '—' }}</td>
                                    <td class="{{ $TD }}">{{ $p['rujukan'] ?: '—' }}</td>
                                    <td class="{{ $TD }}">@if ($p['tanda'])<span class="badge {{ $tanda[$p['tanda']] }}">{{ \App\Support\NilaiRujukan::label($p['tanda']) }}</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach

        <div class="flex gap-2">
            <x-button type="submit" variant="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Hasil</x-button>
            <a class="btn" href="{{ route('lab.cetak', $lab->id) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i> Cetak Hasil</a>
            <a class="btn" href="{{ route('modul.lab') }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Kembali</a>
        </div>
    </form>
</x-layouts.lab>
