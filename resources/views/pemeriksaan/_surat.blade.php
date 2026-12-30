{{-- Surat disimpan sendiri lewat modal, jadi tetap bisa dibuat setelah pemeriksaan dikunci.
     Isian modal tanpa atribut name agar tidak ikut terkirim bersama formulir pemeriksaan. --}}
@php
    $bawaan = [
        'nakes_id' => (string) $pulang['pemberi'], 'mulai' => $hariIni, 'hari' => 1, 'pekerjaan' => '', 'keperluan' => '', 'hasil' => 'Sehat', 'buta_warna' => '', 'catatan' => '',
        'tinggi_badan' => $vital['tinggi_badan'] ?? '', 'berat_badan' => $vital['berat_badan'] ?? '',
        'tekanan_darah' => ($vital['sistole'] ?? null) && ($vital['diastole'] ?? null) ? $vital['sistole'].'/'.$vital['diastole'] : '',
    ];
    $sel = 'border-r border-[#E1E5EA] last:border-r-0 px-3 py-2';
@endphp
<section class="rounded-lg border border-[#D9DFE5] bg-white" x-data="suratKunjungan(@js(['surat' => $surat, 'urlSimpan' => route('pemeriksaan.surat.simpan', $kunjungan->id), 'bawaan' => $bawaan]))">
    <div class="flex items-center justify-between gap-3 border-l-4 border-[#15803D] bg-[#F7F8FB] px-5 py-2">
        <h2 class="m-0 text-[16px] font-bold uppercase">Surat Keterangan</h2>
        <button type="button" class="btn sm p" @click="tambah()"><i class="fa-solid fa-plus" aria-hidden="true"></i> Tambah Surat</button>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full border-collapse text-[14px]">
            <thead>
                <tr class="border-y border-[#D9DFE5] bg-[#F8F9FA] text-left text-[13px] uppercase">
                    <th class="{{ $sel }} font-semibold" style="width:56px">No</th><th class="{{ $sel }} font-semibold">Jenis Surat</th><th class="{{ $sel }} font-semibold">Nomor</th><th class="{{ $sel }} font-semibold">Keterangan</th><th class="{{ $sel }} font-semibold">Dokter</th><th class="{{ $sel }} font-semibold">Tanggal</th><th class="{{ $sel }} w-[1%] text-right font-semibold whitespace-nowrap">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="(s, i) in surat" :key="s.id">
                    <tr class="border-t border-[#EDF0F2]">
                        <td class="{{ $sel }}" x-text="i + 1"></td>
                        <td class="{{ $sel }}"><span class="badge" :class="s.jenis === 'sehat' ? 'b-g' : 'b-o'" x-text="s.judul"></span></td>
                        <td class="{{ $sel }} font-bold whitespace-nowrap" x-text="s.nomor"></td>
                        <td class="{{ $sel }}" x-text="s.ringkas"></td>
                        <td class="{{ $sel }}" x-text="s.dokter"></td>
                        <td class="{{ $sel }} whitespace-nowrap" x-text="s.tanggal"></td>
                        <td class="{{ $sel }} w-[1%] text-right whitespace-nowrap">
                            <a class="btn sm" :href="s.cetak" target="_blank" rel="noopener"><i class="fa-solid fa-print" aria-hidden="true"></i> Cetak</a>
                            <button type="button" class="btn sm" @click="ubah(s)"><i class="fa-solid fa-pen" aria-hidden="true"></i> Edit</button>
                            <button type="button" class="btn sm d" @click="hapus(s)"><i class="fa-solid fa-trash" aria-hidden="true"></i> Hapus</button>
                        </td>
                    </tr>
                </template>
                <tr x-show="!surat.length" class="border-t border-[#EDF0F2]"><td colspan="7" class="muted px-3 py-4 text-center text-[13px]">Belum ada surat.</td></tr>
            </tbody>
        </table>
    </div>

    <div class="ov !fixed z-40 overflow-y-auto" x-show="buka" x-cloak @keydown.escape.window="buka = false">
        <div class="mod" role="dialog" aria-modal="true" aria-labelledby="judul-surat" @keydown.enter.prevent="kirim()">
            <div class="mh"><span id="judul-surat" x-text="asal ? 'Edit Surat ' + asal.nomor : 'Tambah Surat'"></span><button type="button" class="btn sm" @click="buka = false" aria-label="Tutup">&times;</button></div>
            <div class="mb">
                <div class="alert r fw" x-show="galat" x-cloak role="alert"><span x-text="galat"></span></div>
                <label class="fw"><div class="lbl">Jenis Surat</div>
                    <select class="inp" x-model="f.jenis" :disabled="asal">
                        <option value="sehat">Surat Keterangan Sehat</option>
                        <option value="sakit">Surat Keterangan Sakit</option>
                    </select>
                </label>

                <label class="fw" x-show="f.jenis === 'sehat'"><div class="lbl">Keperluan <span class="text-[#B42318]">*</span></div><input class="inp" x-model="f.keperluan" maxlength="150" placeholder="mis. melamar pekerjaan"></label>
                <label class="fh" x-show="f.jenis === 'sehat'"><div class="lbl">Tinggi Badan (cm)</div><input class="inp" type="number" step="0.1" x-model="f.tinggi_badan"></label>
                <label class="fh" x-show="f.jenis === 'sehat'"><div class="lbl">Berat Badan (kg)</div><input class="inp" type="number" step="0.1" x-model="f.berat_badan"></label>
                <label class="fh" x-show="f.jenis === 'sehat'"><div class="lbl">Tekanan Darah</div><input class="inp" x-model="f.tekanan_darah" placeholder="120/80"></label>
                <label class="fh" x-show="f.jenis === 'sehat'"><div class="lbl">Buta Warna</div>
                    <select class="inp" x-model="f.buta_warna">
                        <option value="">— Tidak diperiksa —</option>
                        @foreach (\App\Models\Surat::BUTA_WARNA as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach
                    </select>
                </label>
                <label class="fw" x-show="f.jenis === 'sehat'"><div class="lbl">Hasil</div><select class="inp" x-model="f.hasil"><option>Sehat</option><option>Tidak Sehat</option></select></label>

                <label class="fh" x-show="f.jenis === 'sakit'"><div class="lbl">Mulai Istirahat <span class="text-[#B42318]">*</span></div><input class="inp" type="date" x-model="f.mulai"></label>
                <label class="fh" x-show="f.jenis === 'sakit'"><div class="lbl">Lama (hari) <span class="text-[#B42318]">*</span></div><input class="inp" type="number" min="1" max="90" x-model="f.hari"></label>
                <label class="fw" x-show="f.jenis === 'sakit'"><div class="lbl">Pekerjaan / Instansi</div><input class="inp" x-model="f.pekerjaan" maxlength="120"></label>

                <label class="fw"><div class="lbl">Dokter Pemeriksa <span class="text-[#B42318]">*</span></div>
                    <select class="inp" x-model="f.nakes_id">
                        <option value="">— Pilih —</option>
                        @foreach ($nakes as $nid => $nama)<option value="{{ $nid }}">{{ $nama }}</option>@endforeach
                    </select>
                </label>
                <label class="fw"><div class="lbl">Catatan</div><input class="inp" x-model="f.catatan" maxlength="300"></label>
                <div class="fw muted text-[12.5px]" x-show="f.jenis === 'sakit'">Diagnosa tidak dicantumkan pada surat.</div>
            </div>
            <div class="mf">
                <button type="button" class="btn p" :disabled="sibuk" @click="kirim()"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Simpan</button>
                <button type="button" class="btn" @click="buka = false">Batal</button>
            </div>
        </div>
    </div>
</section>
