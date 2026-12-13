@php
    $umur = $pasien->tgl_lahir->age;
    $info = [
        'Nomor Kartu' => $pasien->no_bpjs ?: '—', 'Nama Pasien' => $pasien->nama, 'Tgl Lahir' => $pasien->tgl_lahir->translatedFormat('d F Y'),
        'Umur' => $umur.' Tahun', 'Alamat' => $alamat ?: '—', 'No. Registrasi' => $registrasi->no_registrasi, 'Poli Tujuan' => $registrasi->antrean->map(fn ($a) => $a->poli->nama.' ('.$a->no_antrean.')')->implode(', '), 'Penjamin' => $kunjungan->jaminan,
    ];
    // Baris isian: [label, [[nama, satuan, keterangan, type, step]]]
    $baris = [
        ['Suhu', [['suhu', '°C', 'Suhu - (25 sd 45)', 'number', '0.1']]],
        ['Saturasi Oksigen', [['saturasi_oksigen', '%', 'Saturasi Oksigen - (0 sd 100)', 'number', '1']]],
        ['Pemeriksaan Fisik', [['tinggi_badan', 'cm', 'Tinggi Badan (cm). Rentang: 30-250 cm', 'number', '0.1'], ['berat_badan', 'kg', 'Berat Badan (kg). Rentang: 2-300 kg', 'number', '0.1'], ['lingkar_perut', 'cm', 'Lingkar Perut - (25 sd 300)', 'number', '0.1']]],
        ['Tekanan Darah', [['sistole', 'mmHg', 'Sistole - (40 sd 250)', 'number', '1'], ['diastole', 'mmHg', 'Diastole - (30 sd 180)', 'number', '1'], ['respiratory_rate', '/ minute', 'Respiratory Rate - (5 sd 70)', 'number', '1'], ['heart_rate', 'bpm', 'Heart Rate - (30 sd 160)', 'number', '1']]],
    ];
@endphp
<x-layouts.app title="Asesmen — {{ $pasien->nama }}">
    <x-nav judul="Antrean Poli">
        <a class="m on" href="{{ route('modul.antrean') }}">Papan Kunjungan</a>
    </x-nav>
    <div class="cp">
        <span class="crumb"><a href="{{ route('modul.antrean', ['tab' => 2]) }}">Antrean Poli</a> / <b>Asesmen · {{ $kunjungan->no_antrean }}</b></span>
    </div>
    <x-pesan />
    <form method="POST" action="{{ route('asesmen.update', $kunjungan->id) }}" x-data="asesmen(@js(['awal' => $awal, 'sebelumnya' => $sebelumnya, 'catatan' => old('catatan')]))" class="m-6 flex flex-col rounded-lg border border-[#D9DFE5] bg-white">
        @csrf
        @method('PUT')
        <div class="flex flex-wrap items-center gap-4 border-b border-[#D9DFE5] px-6 py-4">
            <h1 class="m-0 text-[20px] font-semibold uppercase">Pemeriksaan Tanda Tanda Vital</h1>
            @if ($sebelumnya)
                <label class="ml-auto flex items-center gap-3 italic">
                    Pengisian otomatis dari kunjungan sebelumnya
                    <input type="checkbox" role="switch" class="sr-only peer" x-model="otomatis" @change="ganti()">
                    <span class="relative h-[26px] w-[50px] rounded-full bg-[#BCC6CF] transition peer-checked:bg-[#2E9E5B] peer-focus-visible:outline-2 after:absolute after:top-[3px] after:left-[3px] after:size-5 after:rounded-full after:bg-white after:transition peer-checked:after:translate-x-6" aria-hidden="true"></span>
                    <b class="w-12" x-text="otomatis ? 'Aktif' : 'Nonaktif'"></b>
                </label>
            @endif
        </div>
        <div class="flex flex-col gap-8 p-6 lg:flex-row">
            <div class="flex min-w-0 flex-1 flex-col gap-5">
                <div class="grid items-start gap-3 md:grid-cols-[170px_1fr]">
                    <label for="keluhan" class="font-bold">Keluhan Pasien <span class="text-[#B42318]">*</span></label>
                    <div>
                        <textarea id="keluhan" name="keluhan" rows="3" maxlength="500" class="inp" placeholder="Keluhan utama pasien" required>{{ old('keluhan', $kunjungan->keluhan) }}</textarea>
                        <div class="muted mt-1 text-[13px]">Terisi dari pendaftaran, boleh dilengkapi.</div>
                        @error('keluhan')<div class="mt-1 text-[12px] text-red-700">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="grid items-start gap-3 md:grid-cols-[170px_1fr]">
                    <label for="kesadaran" class="font-bold">Kesadaran <span class="text-[#B42318]">*</span></label>
                    <div>
                        <select id="kesadaran" name="kesadaran" class="inp" x-model="nilai.kesadaran" required>
                            <option value="">— Pilih —</option>
                            @foreach (\App\Models\Asesmen::KESADARAN as $k)
                                <option value="{{ $k }}">{{ $k }}</option>
                            @endforeach
                        </select>
                        @error('kesadaran')<div class="mt-1 text-[12px] text-red-700">{{ $message }}</div>@enderror
                    </div>
                </div>
                @foreach ($baris as [$label, $kolom])
                    <div class="grid items-start gap-3 md:grid-cols-[170px_1fr]">
                        <div class="font-bold">{{ $label }}</div>
                        <div class="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                            @foreach ($kolom as [$nama, $satuan, $ket, $type, $step])
                                <div @class(['sm:col-span-2' => count($kolom) === 1])>
                                    <div class="flex">
                                        <input class="inp !rounded-r-none" type="{{ $type }}" step="{{ $step }}" name="{{ $nama }}" x-model="nilai.{{ $nama }}" aria-label="{{ $ket }}" inputmode="decimal" @required(! in_array($nama, ['saturasi_oksigen', 'lingkar_perut'], true))>
                                        <span class="inline-flex min-w-[64px] items-center justify-center rounded-r-md border border-l-0 border-[#BCC6CF] bg-white px-3">{{ $satuan }}</span>
                                    </div>
                                    <div class="muted mt-1 text-[13px]">{{ $ket }}</div>
                                    @error($nama)<div class="text-[12px] text-red-700">{{ $message }}</div>@enderror
                                </div>
                            @endforeach
                            @if ($label === 'Pemeriksaan Fisik')
                                <div>
                                    <div class="flex">
                                        <input class="inp !rounded-r-none bg-[#EEF0F2]" readonly :value="imtTeks" aria-label="IMT">
                                        <span class="inline-flex min-w-[64px] items-center justify-center rounded-r-md border border-l-0 border-[#BCC6CF] bg-white px-3">kg/m2</span>
                                    </div>
                                    <div class="muted mt-1 text-[13px]"><b>IMT, Kategori BMI :</b> <b class="text-[#1F5FBF]" x-text="kategori ? `(${kategori})` : ''"></b></div>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
                <div class="grid items-start gap-3 md:grid-cols-[170px_1fr]">
                    <label for="catatan" class="font-bold">Catatan Tambahan</label>
                    <input id="catatan" name="catatan" maxlength="500" class="inp" x-model="catatan" placeholder="Catatan Tambahan TTV (Jika Ada) / Opsional / Tidak Wajib">
                </div>
                <div class="flex gap-2 md:pl-[182px]">
                    <x-button type="submit" variant="primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Asesmen</x-button>
                    <a class="btn" href="{{ route('modul.antrean', ['tab' => 2]) }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Kembali</a>
                </div>
            </div>
            <aside class="w-full shrink-0 self-start rounded-md border border-[#D9DFE5] lg:w-[380px]">
                <div class="border-b border-[#D9DFE5] px-4 py-3 font-bold uppercase">Informasi Kunjungan Pasien</div>
                @foreach ($info as $k => $v)
                    <div class="grid grid-cols-[130px_1fr] gap-2 border-b border-[#EEF0F2] px-4 py-2.5 last:border-b-0">
                        <span class="uppercase">{{ $k }}</span><span class="[overflow-wrap:anywhere]">: {{ $v }}</span>
                    </div>
                @endforeach
            </aside>
        </div>
    </form>
</x-layouts.app>
