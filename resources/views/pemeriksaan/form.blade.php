<x-layouts.pemeriksaan title="Pemeriksaan — {{ $pasien->nama }}">
    <div class="cp">
        <span class="crumb">Klinis / <b>Pemeriksaan (SOAP)</b></span>
        <select class="inp !max-w-[340px]" aria-label="Pilih pasien antrean hari ini" onchange="location.href = this.value">
            @foreach ($antrean as $a)
                <option value="{{ route('pemeriksaan.edit', $a->id) }}" @selected($a->id === $kunjungan->id)>{{ $a->no_antrean }} · {{ $a->pasien->nama }} ({{ $a->poli->nama }}) [{{ $a->tahap->label() }}]</option>
            @endforeach
        </select>
    </div>
    <x-pesan />
    <form method="POST" action="{{ route('pemeriksaan.update', $kunjungan->id) }}" class="m-6 flex flex-col gap-4"
          x-data="pemeriksaan(@js(['awal' => $awal, 'tindakan' => $tindakan, 'obat' => $obat, 'labMaster' => $labMaster, 'dokterOrder' => $dokterOrder, 'urlIcd' => route('pemeriksaan.icd'), 'aturan' => $aturanPakai, 'urlDaftar' => route('pemeriksaan.daftar', $kunjungan->id), 'terkunci' => $terkunci]))">
        @csrf
        @method('PUT')

        @php
            $lahir = $pasien->tgl_lahir;
            $selisih = $lahir->diff(now());
            $fmt = fn ($w) => $w ? \Illuminate\Support\Carbon::parse($w)->translatedFormat('d F Y H:i') : '-';
            $akhir = $waktu['periksa'] ?? now();
            $tunggu = $waktu['datang'] ? \Illuminate\Support\Carbon::parse($waktu['datang'])->diff($akhir) : null;
            $kiri = [
                'No. Registrasi' => $kunjungan->registrasi->no_registrasi,
                'Nama / Nomor RM' => new \Illuminate\Support\HtmlString('<b>'.e($pasien->nama).'</b> / <b>'.e($pasien->no_rm).'</b> | '.e($kunjungan->no_antrean)),
                'Tgl Lahir / Umur' => $lahir->translatedFormat('d F Y').' ('.$selisih->y.' Tahun, '.$selisih->m.' Bulan, '.$selisih->d.' Hari)',
                'Jenis Kelamin' => $pasien->jk === 'P' ? 'Perempuan' : 'Laki-laki',
                'Golongan Darah' => $pasien->gol_darah ?: '-',
                'Alamat' => $alamat ?: '-',
                'NIK' => $pasien->nik ?: '-',
                'No. KK' => $pasien->no_kk ?: '-',
                'Nomor HP' => $pasien->telepon ?: '-',
            ];
            $kanan = [
                'Status Pasien' => $lama ? 'PASIEN LAMA' : 'PASIEN BARU',
                'Penjamin' => $kunjungan->jaminan.($pasien->no_bpjs ? ' | No. Kartu: '.$pasien->no_bpjs : ''),
                'Poli / No. Antrean' => $kunjungan->poli->nama.' / '.$kunjungan->no_antrean,
                'Dokter' => $kunjungan->nakes?->nama ?? '-',
                'Tanggal Kunjungan' => $kunjungan->tanggal->translatedFormat('d F Y'),
                'Waktu Datang' => $fmt($waktu['datang']),
                'Waktu Mulai TTV' => $fmt($waktu['ttv']),
                'Mulai Pemeriksaan Dokter' => $fmt($waktu['periksa']),
                'Lama Tunggu' => $tunggu ? ($tunggu->d * 24 + $tunggu->h).' jam '.$tunggu->i.' menit' : '-',
            ];
        @endphp
        <section class="overflow-hidden rounded-lg border border-[#518BB8] bg-white">
            <h2 class="m-0 flex items-center gap-2 bg-[#518BB8] px-5 py-3 text-[18px] font-semibold text-white"><i class="fa-solid fa-user" aria-hidden="true"></i> Profil Pasien</h2>
            <div class="grid gap-6 p-5 lg:grid-cols-[150px_minmax(0,1.2fr)_minmax(0,1fr)]">
                <div class="mx-auto flex size-[140px] items-center justify-center rounded-xl border border-[#D9DFE5] bg-[#F4F7FA] text-[#8AA6BF]">
                    <i class="fa-solid {{ $pasien->jk === 'P' ? 'fa-person-dress' : 'fa-person' }} text-[84px]" aria-hidden="true"></i>
                </div>
                @foreach ([$kiri, $kanan] as $tabel)
                    <table class="h-fit w-full text-[14px]">
                        @foreach ($tabel as $label => $nilai)
                            <tr class="odd:bg-[#F8F8F8]"><th class="w-[38%] px-3 py-2 text-left font-normal">{{ $label }}</th><td class="px-3 py-2">: {{ $nilai }}</td></tr>
                        @endforeach
                    </table>
                @endforeach
            </div>
            @if ($pasien->alergi)
                <div class="alert r m-5 mt-0"><span><b>Peringatan Alergi:</b> {{ $pasien->alergi }}</span></div>
            @endif
            @if ($terkunci)
                <div class="alert g m-5 mt-0"><span><i class="fa-solid fa-lock" aria-hidden="true"></i> Pemeriksaan sudah selesai dan dikunci.</span></div>
            @endif
            @if ($rujukanDari)
                <div class="alert b m-5 mt-0"><span><b>Rujukan internal</b> dari {{ $rujukanDari->poli->nama }} ({{ $rujukanDari->no_antrean }}){{ $rujukanDari->nakes ? ', '.$rujukanDari->nakes->nama : '' }}. Nomor registrasi sama: {{ $kunjungan->registrasi->no_registrasi }}.@if ($kunjungan->rujukan_catatan) Catatan: {{ $kunjungan->rujukan_catatan }}@endif</span></div>
            @endif
        </section>

        <section class="rounded-lg border border-[#D9DFE5] bg-white">
            <h2 class="m-0 border-l-4 border-[#15803D] bg-[#F7F8FB] px-5 py-3 text-[16px] font-bold uppercase">Keluhan Utama</h2>
            <div class="grid items-start gap-3 border-t border-[#EDF0F2] px-5 py-3 md:grid-cols-[220px_1fr]">
                <label for="keluhan" class="font-bold">Keluhan Utama <span class="text-[#B42318]">*</span></label>
                <div>
                    <textarea id="keluhan" name="keluhan_utama" rows="3" maxlength="500" class="inp" x-model="keluhan" @disabled($terkunci) required></textarea>
                    @error('keluhan_utama')<div class="mt-1 text-[12px] text-red-700">{{ $message }}</div>@enderror
                </div>
            </div>
        </section>

        <section class="rounded-lg border border-[#D9DFE5] bg-white">
            <div class="flex items-center justify-between gap-3 border-l-4 border-[#15803D] bg-[#F7F8FB] px-5 py-2">
                <h2 class="m-0 text-[16px] font-bold uppercase">Diagnosa</h2>
                @unless ($terkunci)
                    <button type="button" class="btn sm p" @click="bukaModal('diagnosa')"><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Diagnosa</button>
                @endunless
            </div>
            @error('diagnosa')<div class="px-5 pt-2 text-[12px] text-red-700">{{ $message }}</div>@enderror
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-[14px]">
                    <thead><tr class="border-y border-[#D9DFE5] bg-[#F8F9FA] text-left text-[13px] uppercase"><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 " style="width:56px">No</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">Jenis</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">Kode ICD-10</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">Diagnosa</th>@unless ($terkunci)<th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 text-right w-[1%] whitespace-nowrap">Aksi</th>@endunless</tr></thead>
                    <tbody>
                        <template x-for="(d, i) in diagnosa" :key="d.kode">
                            <tr class="border-t border-[#EDF0F2]">
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2" x-text="i + 1"></td>
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2"><span class="badge" :class="i === 0 ? 'b-g' : 'b-b'" x-text="i === 0 ? 'Primer' : 'Sekunder'"></span></td>
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 font-bold"><span x-text="d.kode"></span><input type="hidden" :name="`diagnosa[${i}][kode]`" :value="d.kode"></td>
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2" x-text="d.nama"></td>
                                @unless ($terkunci)
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 text-right w-[1%] whitespace-nowrap">
                                    <button type="button" class="btn sm" x-show="i > 0" @click="jadikanPrimer(i)">Jadikan Primer</button> <button type="button" class="btn sm d" @click="confirm(`Hapus diagnosa ${diagnosa[i].kode}?`) && diagnosa.splice(i, 1)"><i class="fa-solid fa-trash" aria-hidden="true"></i> Hapus</button>
                                </td>
                            @endunless
                            </tr>
                        </template>
                        <tr x-show="!diagnosa.length" class="border-t border-[#EDF0F2]"><td colspan="5" class="muted px-3 py-4 text-center text-[13px]">Belum ada diagnosa.</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-lg border border-[#D9DFE5] bg-white p-5">
            <h2 class="m-0 mb-3 text-[16px] font-bold">Tanda Vital</h2>
            @if ($vitalDariSebelumnya && ! $terkunci)
                <div class="alert b mb-3"><span>Terisi otomatis dari pemeriksaan TTV sebelumnya ({{ $vitalDariSebelumnya->translatedFormat('d F Y H:i') }}). Periksa dan sesuaikan bila perlu.</span></div>
            @endif
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="lbl" for="kesadaran">Kesadaran</label>
                    <select id="kesadaran" name="kesadaran" class="inp" @disabled($terkunci)>
                        <option value="">— Pilih —</option>
                        @foreach (\App\Models\Asesmen::KESADARAN as $k)<option value="{{ $k }}" @selected(old('kesadaran', $vital['kesadaran'] ?? '') === $k)>{{ $k }}</option>@endforeach
                    </select>
                    @error('kesadaran')<div class="text-[12px] text-red-700">{{ $message }}</div>@enderror
                </div>
                @foreach ([['suhu', 'Suhu (°C)', '0.1', 'mis. 36.5'], ['sistole', 'Sistole (mmHg)', '1', 'mis. 120'], ['diastole', 'Diastole (mmHg)', '1', 'mis. 80'], ['heart_rate', 'Nadi (x/mnt)', '1', 'mis. 80'], ['respiratory_rate', 'RR (x/mnt)', '1', 'mis. 20'], ['berat_badan', 'BB (kg)', '0.1', 'mis. 60'], ['tinggi_badan', 'TB (cm)', '0.1', 'mis. 165'], ['saturasi_oksigen', 'SpO2 (%)', '1', 'mis. 98'], ['lingkar_perut', 'Lingkar Perut (cm)', '0.1', 'mis. 80']] as [$n, $l, $step, $ph])
                    <div>
                        <label class="lbl" for="v-{{ $n }}">{{ $l }}</label>
                        <input id="v-{{ $n }}" class="inp" type="number" step="{{ $step }}" placeholder="{{ $ph }}" name="{{ $n }}" value="{{ old($n, $vital[$n] ?? '') }}" @disabled($terkunci)>
                        @error($n)<div class="text-[12px] text-red-700">{{ $message }}</div>@enderror
                    </div>
                @endforeach
            </div>
        </section>

        <section class="rounded-lg border border-[#D9DFE5] bg-white">
            <div class="flex items-center justify-between gap-3 border-l-4 border-[#15803D] bg-[#F7F8FB] px-5 py-2">
                <h2 class="m-0 text-[16px] font-bold uppercase">Tindakan</h2>
                @unless ($terkunci)
                    <button type="button" class="btn sm p" @click="bukaModal('tindakan')"><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Tindakan</button>
                @endunless
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-[14px]">
                    <thead><tr class="border-y border-[#D9DFE5] bg-[#F8F9FA] text-left text-[13px] uppercase"><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 " style="width:56px">No</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">Kode</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">Tindakan</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 text-right">Tarif</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 text-right">Jumlah</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 text-right">Subtotal</th>@unless ($terkunci)<th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 text-right w-[1%] whitespace-nowrap">Aksi</th>@endunless</tr></thead>
                    <tbody>
                        <template x-for="(t, i) in tindakan" :key="i">
                            <tr class="border-t border-[#EDF0F2]">
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2" x-text="i + 1"></td>
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2" x-text="t.kode"></td>
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 font-bold"><span x-text="t.nama"></span><input type="hidden" :name="`tindakan[${i}][kode]`" :value="t.kode"><input type="hidden" :name="`tindakan[${i}][qty]`" :value="t.qty"></td>
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 text-right" x-text="rupiah(t.tarif)"></td>
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 text-right" x-text="t.qty"></td>
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 text-right" x-text="rupiah(t.tarif * (Number(t.qty) || 1))"></td>
                                @unless ($terkunci)
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 text-right w-[1%] whitespace-nowrap">
                                    <button type="button" class="btn sm" @click="bukaModal('tindakan', i)"><i class="fa-solid fa-pen" aria-hidden="true"></i> Edit</button>
                                    <button type="button" class="btn sm d" @click="confirm(`Hapus tindakan ${tindakan[i].nama}?`) && tindakan.splice(i, 1)"><i class="fa-solid fa-trash" aria-hidden="true"></i> Hapus</button>
                                </td>
                            @endunless
                            </tr>
                        </template>
                        <tr x-show="!tindakan.length" class="border-t border-[#EDF0F2]"><td colspan="7" class="muted px-3 py-4 text-center text-[13px]">Belum ada tindakan.</td></tr>
                    </tbody>
                    <tfoot x-show="tindakan.length"><tr class="border-t border-[#D9DFE5] font-bold"><td colspan="5" class="px-3 py-2 text-right">Total tindakan</td><td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 text-right" x-text="rupiah(total)"></td>@unless ($terkunci)<td></td>@endunless</tr></tfoot>
                </table>
            </div>
        </section>

        <section class="rounded-lg border border-[#D9DFE5] bg-white">
            <div class="flex items-center justify-between gap-3 border-l-4 border-[#15803D] bg-[#F7F8FB] px-5 py-2">
                <h2 class="m-0 text-[16px] font-bold uppercase">Order Laboratorium</h2>
                @unless ($terkunci)
                    <button type="button" class="btn sm p" @click="bukaModal('lab')"><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Order Lab</button>
                @endunless
            </div>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-[14px]">
                    <thead><tr class="border-y border-[#D9DFE5] bg-[#F8F9FA] text-left text-[13px] uppercase"><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 " style="width:56px">No</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">Pemeriksaan</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">Hasil</th>@unless ($terkunci)<th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 text-right w-[1%] whitespace-nowrap">Aksi</th>@endunless</tr></thead>
                    <template x-for="g in labPermintaan()" :key="g.id">
                        <tbody>
                            <tr class="border-t border-[#D9DFE5] bg-[#F2F4F7]">
                                <td colspan="4" class="px-3 py-2 text-[13px]">
                                    <b>Permintaan #<span x-text="g.no"></span></b>
                                    <span class="muted"> · Dokter pengorder: </span><b x-text="g.dokter || '—'"></b>
                                    <span class="muted" x-text="g.baru ? ' · belum disimpan' : (g.waktu ? ` · ${g.waktu}` : '')"></span>
                                    <span x-show="g.petugas"><span class="muted"> · Petugas lab: </span><b x-text="g.petugas"></b></span>
                                    <span class="badge b-g ml-2" x-text="`${g.item.length} pemeriksaan`"></span>
                                </td>
                            </tr>
                            <template x-for="{ l, i } in g.item" :key="l.kode">
                                <tr class="border-t border-[#EDF0F2]">
                                    <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2" x-text="i + 1"></td>
                                    <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 font-bold"><span x-text="l.nama"></span><input type="hidden" :name="`lab_order[${i}][nama]`" :value="l.nama"><input type="hidden" :name="`lab_order[${i}][kode]`" :value="l.kode"><input type="hidden" :name="`lab_order[${i}][permintaan]`" :value="l.permintaan"></td>
                                    <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2">
                                        <span class="badge b-g" x-show="l.status === 'Selesai'">Selesai</span>
                                        <span class="badge b-o" x-show="l.parameter.length && l.status !== 'Selesai'">Sebagian</span>
                                        <button type="button" class="lk" x-show="l.parameter.length" @click="lihat = l">Lihat Hasil</button>
                                        <span x-show="!l.parameter.length && l.hasil" x-text="`${l.hasil} ${l.satuan ?? ''}`"></span>
                                        <span class="muted" x-show="!l.parameter.length && !l.hasil">Menunggu hasil</span>
                                    </td>
                                    @unless ($terkunci)
                                        <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 text-right w-[1%] whitespace-nowrap">
                                            <button type="button" class="btn sm d" x-show="!l.hasil && !l.parameter.length" @click="confirm(`Hapus order lab ${l.nama}?`) && lab.splice(i, 1)"><i class="fa-solid fa-trash" aria-hidden="true"></i> Hapus</button>
                                        </td>
                                    @endunless
                                </tr>
                            </template>
                        </tbody>
                    </template>
                    <tbody x-show="!lab.length"><tr class="border-t border-[#EDF0F2]"><td colspan="4" class="muted px-3 py-4 text-center text-[13px]">Tidak ada order lab.</td></tr></tbody>
                </table>
            </div>
        </section>

        <section class="rounded-lg border border-[#D9DFE5] bg-white">
            <div class="flex items-center justify-between gap-3 border-l-4 border-[#15803D] bg-[#F7F8FB] px-5 py-2">
                <h2 class="m-0 text-[16px] font-bold uppercase">Resep Obat</h2>
                @unless ($terkunci)
                    <button type="button" class="btn sm p" @click="bukaModal('resep')"><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Obat</button>
                @endunless
            </div>
            @error('resep.*.aturan')<div class="px-5 pt-2 text-[12px] text-red-700">{{ $message }}</div>@enderror
            <div class="overflow-x-auto">
                <table class="w-full border-collapse text-[14px]">
                    <thead><tr class="border-y border-[#D9DFE5] bg-[#F8F9FA] text-left text-[13px] uppercase"><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 " style="width:56px">No</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">Nama Obat</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 text-right">Jumlah</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">Aturan Pakai</th>@unless ($terkunci)<th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 text-right w-[1%] whitespace-nowrap">Aksi</th>@endunless</tr></thead>
                    <tbody>
                        <template x-for="(r, i) in resep" :key="i">
                            <tr class="border-t border-[#EDF0F2]">
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2" x-text="i + 1"></td>
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 font-bold"><span x-text="r.nama"></span><input type="hidden" :name="`resep[${i}][obat_id]`" :value="r.obat_id"></td>
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 text-right"><span x-text="r.qty"></span><input type="hidden" :name="`resep[${i}][qty]`" :value="r.qty"></td>
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2"><span x-text="r.aturan"></span><input type="hidden" :name="`resep[${i}][aturan]`" :value="r.aturan"></td>
                                @unless ($terkunci)
                                <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 text-right w-[1%] whitespace-nowrap">
                                    <button type="button" class="btn sm" @click="bukaModal('resep', i)"><i class="fa-solid fa-pen" aria-hidden="true"></i> Edit</button>
                                    <button type="button" class="btn sm d" @click="confirm(`Hapus obat ${resep[i].nama}?`) && resep.splice(i, 1)"><i class="fa-solid fa-trash" aria-hidden="true"></i> Hapus</button>
                                </td>
                            @endunless
                            </tr>
                        </template>
                        <tr x-show="!resep.length" class="border-t border-[#EDF0F2]"><td colspan="5" class="muted px-3 py-4 text-center text-[13px]">Belum ada resep obat.</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-lg border border-[#D9DFE5] bg-white"
            x-data="rujukInternal(@js(['poli' => $poliRujukan, 'jadwal' => $jadwalRujukan, 'tanggal' => $kunjungan->tanggal->toDateString(), 'url' => route('pemeriksaan.rujuk', $kunjungan->id), 'terkirim' => $rujukan->map(fn ($r) => ['id' => $r->id, 'no_antrean' => $r->no_antrean, 'poli' => $r->poli->nama, 'dokter' => $r->nakes?->nama ?? 'Tidak ditentukan', 'catatan' => $r->rujukan_catatan, 'status' => $r->tahap->label()])->all()]))">
            <div class="flex items-center justify-between gap-3 border-l-4 border-[#15803D] bg-[#F7F8FB] px-5 py-2">
                <h2 class="m-0 text-[16px] font-bold uppercase">Rujuk Internal</h2>
                @unless ($terkunci)
                    <button type="button" class="btn sm p" @click="buka = true; pesan = ''"><i class="fa-solid fa-share" aria-hidden="true"></i> Rujuk Pasien</button>
                @endunless
            </div>
            <div class="border-t border-[#EDF0F2]">
                <div class="alert g m-3" x-show="sukses" x-cloak role="status"><span x-text="sukses"></span></div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-[14px]">
                        <thead><tr class="border-y border-[#D9DFE5] bg-[#F8F9FA] text-left text-[13px] uppercase"><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 " style="width:56px">No</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">No. Antrean</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">Poli Tujuan</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">Dokter</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">Catatan</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA] last:border-r-0 ">Status</th></tr></thead>
                        <tbody>
                            <template x-for="(r, i) in terkirim" :key="r.id">
                                <tr class="border-t border-[#EDF0F2]">
                                    <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2" x-text="i + 1"></td>
                                    <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2"><span class="badge b-g" x-text="r.no_antrean"></span></td>
                                    <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2 font-bold" x-text="r.poli"></td>
                                    <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2" x-text="r.dokter"></td>
                                    <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2" x-text="r.catatan || '—'"></td>
                                    <td class="border-r border-[#E1E5EA] last:border-r-0 px-3 py-2"><span class="badge" x-text="r.status"></span></td>
                                </tr>
                            </template>
                            <tr x-show="!terkirim.length" class="border-t border-[#EDF0F2]"><td colspan="6" class="muted px-3 py-4 text-center text-[13px]">Belum ada rujukan internal. Pasien yang dirujuk memakai nomor registrasi yang sama dan langsung menunggu dokter di poli sakit tujuan.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            @unless ($terkunci)
                <div class="ov !fixed z-40" x-show="buka" x-cloak @keydown.escape.window="buka = false">
                    <div class="mod" role="dialog" aria-modal="true" aria-labelledby="judul-rujuk">
                        <div class="mh"><span id="judul-rujuk">Rujuk Internal ke Poli Sakit</span><button type="button" class="btn sm" @click="buka = false" aria-label="Tutup">&times;</button></div>
                        <div class="mb">
                            <div class="fw muted">Nomor registrasi tetap sama. Pasien langsung mendapat nomor antrean terakhir poli tujuan dan menunggu dokter.</div>
                            <div class="alert r fw" x-show="pesan" x-cloak role="alert"><span x-text="pesan"></span></div>
                            <label class="fw"><div class="lbl">Poli Tujuan</div>
                                <select class="inp" x-model="poliId" @change="nakesId = ''">
                                    <option value="">— Pilih poli —</option>
                                    <template x-for="p in poli" :key="p.id"><option :value="p.id" x-text="p.nama"></option></template>
                                </select>
                            </label>
                            <label class="fw"><div class="lbl">Dokter Pelayanan (sesuai jadwal)</div>
                                <select class="inp" x-model="nakesId">
                                    <option value="">— Tidak ditentukan —</option>
                                    <template x-for="d in dokter()" :key="d.id"><option :value="d.id" x-text="`${d.nama} (${d.jam})`"></option></template>
                                </select>
                            </label>
                            <label class="fw"><div class="lbl">Catatan Rujukan</div>
                                <input class="inp" x-model="catatan" maxlength="500" placeholder="mis. ibu hamil, perlu pemeriksaan kehamilan">
                            </label>
                        </div>
                        <div class="mf">
                            <button type="button" class="btn p" :disabled="!poliId || kirim" @click="rujuk()"><i class="fa-solid fa-share" aria-hidden="true"></i> Rujuk Pasien</button>
                            <button type="button" class="btn" @click="buka = false">Batal</button>
                        </div>
                    </div>
                </div>
            @endunless
        </section>

        <section class="rounded-lg border border-[#D9DFE5] bg-white"
            x-data="rujukVertikal(@js(['status' => $pulang['status'], 'awal' => $rujukanPcare, 'urls' => $urlRujukan, 'hariIni' => $hariIni]))">
            <h2 class="m-0 border-l-4 border-[#15803D] bg-[#F7F8FB] px-5 py-3 text-[16px] font-bold uppercase">Informasi Pulang</h2>
            @php($baris = fn (string $label) => 'grid items-start gap-3 border-t border-[#EDF0F2] px-5 py-3 md:grid-cols-[220px_1fr]')
            <div class="{{ $baris('') }}">
                <label for="status_pulang" class="font-bold">Status Pulang</label>
                <div>
                    <select id="status_pulang" name="status_pulang" class="inp" x-model="status" @change="ganti()" @disabled($terkunci)>
                        @foreach (\App\Models\Pemeriksaan::STATUS_PULANG as $o)<option value="{{ $o }}" @selected($pulang['status'] === $o)>{{ mb_strtoupper($o) }}</option>@endforeach
                    </select>
                    @error('status_pulang')<div class="text-[12px] text-red-700">{{ $message }}</div>@enderror
                    @if (in_array($pulangTersimpan, ['Rujuk Vertikal', 'Rujuk Horizontal'], true))
                        <a href="{{ route('pemeriksaan.surat-rujukan', $kunjungan->id) }}" target="_blank" rel="noopener" class="btn sm mt-2 w-fit" x-show="status === @js($pulangTersimpan)">
                            <i class="fa-solid fa-print" aria-hidden="true"></i> Cetak Surat Rujukan
                        </a>
                    @endif
                </div>
            </div>
            <div class="{{ $baris('') }}" x-show="status === 'Rujuk Vertikal'" x-cloak>
                <span class="font-bold">Faskes Rujukan</span>
                <div>
                    <template x-if="status === 'Rujuk Vertikal' && pilih">
                        <div>
                            <template x-for="[k, v] in Object.entries(pilih)" :key="k"><input type="hidden" :name="`rujukan[${k}]`" :value="v ?? ''"></template>
                        </div>
                    </template>
                    <div class="flex flex-wrap items-start justify-between gap-3 rounded-lg border border-[#BFE0CB] bg-[#F1F9F4] px-4 py-3" x-show="pilih">
                        <div class="text-[13.5px] leading-relaxed">
                            <div class="text-[15px] font-bold"><span x-text="pilih?.nmppk"></span> <span class="muted font-normal" x-text="`(${pilih?.kdppk})`"></span></div>
                            <div>Spesialis: <b x-text="pilih?.nmSpesialis || '—'"></b> · Subspesialis: <b x-text="pilih?.nmSubSpesialis || '—'"></b></div>
                            <div x-show="pilih?.nmSarana">Sarana: <b x-text="pilih?.nmSarana"></b></div>
                            <div>Tanggal rujuk: <b x-text="tanggal(pilih?.tglEstRujuk)"></b></div>
                        </div>
                        @unless ($terkunci)
                            <button type="button" class="btn sm" @click="bukaModal()"><i class="fa-solid fa-pen" aria-hidden="true"></i> Ubah</button>
                        @endunless
                    </div>
                    <div class="flex flex-wrap items-center gap-3" x-show="!pilih">
                        <span class="text-[13px] text-[#B42318]">Faskes rujukan belum dipilih.</span>
                        @unless ($terkunci)
                            <button type="button" class="btn sm p" @click="bukaModal()"><i class="fa-solid fa-hospital" aria-hidden="true"></i> Pilih Faskes Rujukan</button>
                        @endunless
                    </div>
                    @error('rujukan.kdppk')<div class="text-[12px] text-red-700">{{ $message }}</div>@enderror
                    @error('rujukan.kdSubSpesialis')<div class="text-[12px] text-red-700">{{ $message }}</div>@enderror
                    @error('rujukan.tglEstRujuk')<div class="text-[12px] text-red-700">{{ $message }}</div>@enderror
                </div>
            </div>
            @unless ($terkunci)
                <div class="ov !fixed z-40" x-show="buka" x-cloak @keydown.escape.window="buka = false">
                    <div class="mod !max-w-[860px]" role="dialog" aria-modal="true" aria-labelledby="judul-rujuk-vertikal">
                        <div class="mh"><span id="judul-rujuk-vertikal">Rujuk Vertikal — Spesialis</span><button type="button" class="btn sm" @click="buka = false" aria-label="Tutup">&times;</button></div>
                        <div class="mb">
                            <div class="alert r fw" x-show="galat" x-cloak role="alert"><span x-text="galat"></span></div>
                            <div class="fw grid gap-3 md:grid-cols-2">
                                <label class="min-w-0"><div class="lbl">Spesialis <span class="muted font-normal" x-show="muat === 'spesialis'" x-cloak>memuat…</span></div>
                                    <select x-ref="spesialis"></select>
                                </label>
                                <label class="min-w-0"><div class="lbl">Subspesialis <span class="muted font-normal" x-show="muat === 'sub'" x-cloak>memuat…</span></div>
                                    <select x-ref="subspesialis" disabled></select>
                                    <div class="muted mt-1 text-[12.5px]" x-show="kdSpesialis && muat !== 'sub' && !subspesialis.length" x-cloak>Spesialis ini tidak memiliki subspesialis di referensi BPJS. Pilih spesialis lain.</div>
                                </label>
                            </div>
                            <label class="fw"><div class="lbl">Sarana (opsional)</div>
                                <select x-ref="sarana"></select>
                            </label>
                            <label class="fw"><div class="lbl">Tanggal Rujuk</div>
                                <input class="inp" type="date" x-model="tgl" :min="hariIni" @change="faskes = null">
                            </label>
                            <div class="fw">
                                <button type="button" class="btn p" :disabled="!bisaCari()" @click="cari()"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> <span x-text="muat === 'faskes' ? 'Mencari…' : 'Tampilkan Faskes Rujukan'"></span></button>
                            </div>
                            <div class="fw" x-show="faskes !== null" x-cloak>
                                <div class="muted mb-1 text-[13px]" x-show="!faskes?.length">Tidak ada faskes rujukan untuk pilihan ini. Coba subspesialis, sarana, atau tanggal lain.</div>
                                <div class="max-h-[360px] overflow-auto rounded-lg border border-[#E1E5EA]" x-show="faskes?.length">
                                    <table class="w-full border-collapse text-[13px]">
                                        <thead class="sticky top-0 bg-[#F7F8FB] text-left"><tr><th class="px-3 py-2">Rumah Sakit</th><th class="px-3 py-2">Kelas</th><th class="px-3 py-2 text-right">Jarak</th><th class="px-3 py-2 text-right">Kapasitas</th><th class="px-3 py-2"></th></tr></thead>
                                        <tbody>
                                            <template x-for="f in faskes" :key="f.kdppk">
                                                <tr class="border-t border-[#EDF0F2] align-top">
                                                    <td class="px-3 py-2"><div class="font-bold" x-text="f.nama"></div><div class="muted" x-text="`${f.kdppk} · ${f.wilayah}`"></div><div class="muted" x-text="f.alamat"></div><div class="muted" x-show="f.jadwal" x-text="f.jadwal"></div></td>
                                                    <td class="px-3 py-2" x-text="f.kelas || '—'"></td>
                                                    <td class="px-3 py-2 text-right whitespace-nowrap" x-text="`${f.jarak_km} km`"></td>
                                                    <td class="px-3 py-2 text-right whitespace-nowrap" x-text="f.kapasitas ? `${f.jml_rujuk}/${f.kapasitas} (${f.persentase}%)` : '—'"></td>
                                                    <td class="px-3 py-2 text-right"><button type="button" class="btn sm p" @click="pilihFaskes(f)">Pilih</button></td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <div class="mf"><button type="button" class="btn" @click="buka = false">Tutup</button></div>
                    </div>
                </div>
            @endunless
            <div class="{{ $baris('') }}">
                <label for="pemberi" class="font-bold">Pemberi Layanan</label>
                <div>
                    <select id="pemberi" name="pemberi_layanan_id" x-data="pilihCari" @disabled($terkunci)>
                        <option value="">— Pilih —</option>
                        @foreach ($nakes as $nid => $nama)<option value="{{ $nid }}" @selected($pulang['pemberi'] === $nid)>{{ $nama }}</option>@endforeach
                    </select>
                    @error('pemberi_layanan_id')<div class="text-[12px] text-red-700">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="{{ $baris('') }}">
                <label for="prognosa" class="font-bold">Prognosa</label>
                <div class="grid gap-3 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                    <select id="prognosa" name="prognosa" class="inp" @disabled($terkunci)>
                        @foreach (\App\Models\Pemeriksaan::PROGNOSA as $o)<option value="{{ $o }}" @selected($pulang['prognosa'] === $o)>{{ $o }}</option>@endforeach
                    </select>
                    <input class="inp" name="catatan_prognosa" maxlength="200" value="{{ $pulang['catatan'] }}" placeholder="Catatan Prognosa" aria-label="Catatan prognosa" @disabled($terkunci)>
                </div>
            </div>
            @foreach (['masuk' => 'Tanggal & Jam Masuk', 'pulang' => 'Tanggal & Jam Pulang'] as $k => $label)
                <div class="{{ $baris('') }}">
                    <span class="font-bold">{{ $label }}</span>
                    <div class="grid gap-3 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                        <input class="inp" type="date" name="{{ $k }}_tgl" value="{{ old($k.'_tgl', $pulang[$k]['tgl']) }}" aria-label="Tanggal {{ $k }}" @disabled($terkunci)>
                        <input class="inp" type="time" name="{{ $k }}_jam" value="{{ old($k.'_jam', $pulang[$k]['jam']) }}" aria-label="Jam {{ $k }}" @disabled($terkunci)>
                    </div>
                    @error($k.'_tgl')<div class="text-[12px] text-red-700 md:col-start-2">{{ $message }}</div>@enderror
                </div>
            @endforeach
            <div class="{{ $baris('') }}">
                <span class="font-bold">Rencana Kontrol</span>
                <div class="flex gap-6">
                    @foreach ([1 => 'Ya', 0 => 'Tidak'] as $v => $l)
                        <label class="flex items-center gap-2 font-bold"><input type="radio" name="rencana_kontrol" value="{{ $v }}" @checked((int) $pulang['kontrol'] === $v) @disabled($terkunci)> {{ $l }}</label>
                    @endforeach
                </div>
            </div>
        </section>

        @unless ($terkunci)
            <div class="flex flex-wrap items-center justify-end gap-2">
                <span class="mr-auto text-[13px]" :class="simpan.galat ? 'text-red-700' : 'muted'" x-text="simpan.teks ? `Diagnosa, tindakan & resep: ${simpan.teks}` : 'Diagnosa, tindakan & resep tersimpan otomatis saat ditambah atau dihapus.'" aria-live="polite"></span>
                <a class="btn" href="{{ route('modul.pemeriksaan') }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Kembali</a>
                <button type="submit" class="btn" name="aksi" value="draft"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan Draft</button>
                <button type="submit" class="btn p" name="aksi" value="selesai" onclick="return confirm('Selesaikan dan kunci pemeriksaan ini?')"><i class="fa-solid fa-lock" aria-hidden="true"></i> Selesai &amp; Kunci</button>
            </div>
        @endunless
        <div class="ov !fixed z-40 overflow-y-auto" x-show="lihat" x-cloak @keydown.escape.window="lihat = null">
            <div class="mod !max-w-[860px]" role="dialog" aria-modal="true" aria-label="Hasil laboratorium">
                <div class="mh"><span x-text="'Hasil Lab: ' + lihat?.nama"></span><button type="button" class="btn sm" @click="lihat = null" aria-label="Tutup">&times;</button></div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-[14px]">
                        <thead><tr class="border-y border-[#D9DFE5] bg-[#F8F9FA] text-left text-[13px] uppercase"><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA]" style="width:56px">No</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA]">Parameter</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA]">Hasil</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA]">Satuan</th><th class="px-3 py-2 font-semibold border-r border-[#E1E5EA]">Nilai Normal</th><th class="px-3 py-2 font-semibold">Keterangan</th></tr></thead>
                        <tbody>
                            <template x-for="(p, i) in lihat?.parameter ?? []" :key="i">
                                <tr class="border-t border-[#EDF0F2]">
                                    <td class="px-3 py-2 border-r border-[#E1E5EA]" x-text="i + 1"></td>
                                    <td class="px-3 py-2 border-r border-[#E1E5EA] font-bold" x-text="p.nama"></td>
                                    <td class="px-3 py-2 border-r border-[#E1E5EA]" x-text="p.hasil || '—'"></td>
                                    <td class="px-3 py-2 border-r border-[#E1E5EA]" x-text="p.satuan || '—'"></td>
                                    <td class="px-3 py-2 border-r border-[#E1E5EA]" x-text="p.rujukan || '—'"></td>
                                    <td class="px-3 py-2"><span class="badge" :class="{ H: 'b-r', L: 'b-b', A: 'b-o' }[p.flag]" x-show="p.flag" x-text="{ H: 'Tinggi', L: 'Rendah', A: 'Abnormal' }[p.flag]"></span></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <div class="mf"><button type="button" class="btn" @click="lihat = null">Tutup</button></div>
            </div>
        </div>
        @unless ($terkunci)
            <div class="ov !fixed z-40" x-show="modal === 'diagnosa'" x-cloak @keydown.escape.window="modal = ''">
                <div class="mod" role="dialog" aria-modal="true" aria-label="Diagnosa">
                    <div class="mh"><span x-text="idx === null ? 'Tambah Diagnosa' : 'Ubah Diagnosa'"></span><button type="button" class="btn sm" @click="modal = ''" aria-label="Tutup">&times;</button></div>
                    <div class="mb">
                        <div class="alert r fw" x-show="modal === 'diagnosa' && galatModal" x-cloak role="alert"><span x-text="galatModal"></span></div>
                        <label class="fw"><div class="lbl">Diagnosa (ICD-10)</div><select x-ref="icd" autocomplete="off"></select></label>
                    </div>
                    <div class="mf">
                        <button type="button" class="btn p" @click="simpanModal()"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan</button>
                        <button type="button" class="btn" @click="modal = ''">Batal</button>
                    </div>
                </div>
            </div>
            <div class="ov !fixed z-40" x-show="modal === 'tindakan'" x-cloak @keydown.escape.window="modal = ''">
                <div class="mod" role="dialog" aria-modal="true" aria-label="Tindakan">
                    <div class="mh"><span x-text="idx === null ? 'Tambah Tindakan' : 'Ubah Tindakan'"></span><button type="button" class="btn sm" @click="modal = ''" aria-label="Tutup">&times;</button></div>
                    <div class="mb">
                        <div class="alert r fw" x-show="modal === 'tindakan' && galatModal" x-cloak role="alert"><span x-text="galatModal"></span></div>
                        <label class="fw"><div class="lbl">Tindakan Layanan</div>
                            <select x-ref="tindakan" autocomplete="off">
                                <option value=""></option>
                                @foreach ($tindakan as $t)<option value="{{ $t['kode'] }}">{{ $t['kode'] }} · {{ $t['nama'] }} (Rp {{ number_format($t['tarif'], 0, ',', '.') }})</option>@endforeach
                            </select>
                        </label>
                        <label class="fw"><div class="lbl">Jumlah</div><input class="inp !max-w-[140px]" type="number" min="1" max="99" x-model="f.qtyTindakan" @keydown.enter.prevent="simpanModal()"></label>
                    </div>
                    <div class="mf">
                        <button type="button" class="btn p" @click="simpanModal()"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan</button>
                        <button type="button" class="btn" @click="modal = ''">Batal</button>
                    </div>
                </div>
            </div>
            <div class="ov !fixed z-40" x-show="modal === 'lab'" x-cloak @keydown.escape.window="modal = ''">
                <div class="mod" role="dialog" aria-modal="true" aria-label="Order Lab">
                    <div class="mh"><span>Tambah Order Lab</span><button type="button" class="btn sm" @click="modal = ''" aria-label="Tutup">&times;</button></div>
                    <div class="mb">
                        <div class="alert r fw" x-show="modal === 'lab' && galatModal" x-cloak role="alert"><span x-text="galatModal"></span></div>
                        @if ($labMaster)
                            <label class="fw"><div class="lbl">Cari Pemeriksaan</div>
                                <input class="inp" type="search" x-model="f.labCari" placeholder="Ketik nama atau kelompok, mis. darah, urin" @keydown.enter.prevent>
                            </label>
                            <div class="fw max-h-[380px] overflow-y-auto rounded-md border border-[#D9DFE5]">
                                <template x-for="g in labGrup()" :key="g.kelompok">
                                    <div>
                                        <label class="sticky top-0 flex cursor-pointer items-center gap-3 border-b border-[#D9DFE5] bg-[#F7F8FB] px-3 py-2 font-bold uppercase">
                                            <input type="checkbox" class="size-5" :checked="grupLengkap(g)" @change="pilihGrup(g, $event.target.checked)" :aria-label="`Pilih semua ${g.kelompok}`">
                                            <span x-text="g.kelompok"></span>
                                        </label>
                                        <template x-for="m in g.item" :key="m.kode">
                                            <label class="flex items-center gap-3 border-b border-[#EDF0F2] px-3 py-2" :class="sudahDiorder(m.kode) ? 'opacity-60' : 'cursor-pointer hover:bg-[#F8F9FA]'">
                                                <input type="checkbox" class="size-5" :value="m.kode" x-model="f.labPilih" :disabled="sudahDiorder(m.kode)">
                                                <span class="min-w-0 flex-1" x-text="m.nama"></span>
                                                <span class="badge b-g" x-show="sudahDiorder(m.kode)">Sudah diorder</span>
                                            </label>
                                        </template>
                                    </div>
                                </template>
                                <div class="muted px-3 py-6 text-center text-[13px]" x-show="!labGrup().length">Tidak ada pemeriksaan yang cocok.</div>
                            </div>
                        @else
                            <div class="alert b fw"><span>Belum ada tindakan lab yang dipilih puskesmas. Pilih dulu dari katalog di <a class="lk" href="{{ route('lab.master', ['tab' => 'katalog']) }}">modul Laboratorium</a>.</span></div>
                        @endif
                    </div>
                    <div class="mf">
                        <span class="muted mr-auto text-[13px]" x-show="f.labPilih.length" x-text="`${f.labPilih.length} pemeriksaan dipilih`"></span>
                        @if ($labMaster)
                            <button type="button" class="btn p" @click="simpanModal()"><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Order</button>
                        @endif
                        <button type="button" class="btn" @click="modal = ''">Batal</button>
                    </div>
                </div>
            </div>
            <div class="ov !fixed z-40" x-show="modal === 'resep'" x-cloak @keydown.escape.window="modal = ''">
                <div class="mod" role="dialog" aria-modal="true" aria-label="Obat">
                    <div class="mh"><span x-text="idx === null ? 'Tambah Obat' : 'Ubah Obat'"></span><button type="button" class="btn sm" @click="modal = ''" aria-label="Tutup">&times;</button></div>
                    <div class="mb">
                        <div class="alert r fw" x-show="modal === 'resep' && galatModal" x-cloak role="alert"><span x-text="galatModal"></span></div>
                        <label class="fw"><div class="lbl">Obat</div>
                            <select x-ref="obat" autocomplete="off">
                                <option value=""></option>
                                @foreach ($obat as $o)<option value="{{ $o['id'] }}">{{ $o['kode'] }} · {{ $o['nama'] }}{{ $o['sediaan'] ? ' ('.$o['sediaan'].')' : '' }}</option>@endforeach
                            </select>
                        </label>
                        <label class="fw"><div class="lbl">Jumlah</div><input class="inp !max-w-[140px]" type="number" min="1" x-model="f.qty" @keydown.enter.prevent="simpanModal()"></label>
                        <label class="fw"><div class="lbl">Aturan Pakai</div>
                            <select x-ref="aturan" autocomplete="off" aria-label="Aturan pakai">
                                <option value=""></option>
                                @foreach ($aturanPakai as $a)<option value="{{ $a }}">{{ $a }}</option>@endforeach
                            </select>
                        </label>
                    </div>
                    <div class="mf">
                        <button type="button" class="btn p" @click="simpanModal()"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan</button>
                        <button type="button" class="btn" @click="modal = ''">Batal</button>
                    </div>
                </div>
            </div>
        @endunless
    </form>
</x-layouts.pemeriksaan>
