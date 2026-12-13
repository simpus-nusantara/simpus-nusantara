@props(['jenis', 'label'])
<div x-data="referensi(@js(route('bpjs.referensi', $jenis)))" @referensi-pcare.window="tampil({{ $jenis === 'obat' ? 'false' : 'true' }})">
    <div class="ov !fixed z-40" x-show="buka" x-cloak @keydown.escape.window="buka = false">
        <div class="mod !max-w-[760px]" role="dialog" aria-modal="true" aria-label="Referensi {{ $label }} PCare">
            <div class="mh">Referensi {{ $label }} PCare (BPJS)<button type="button" class="btn sm" aria-label="Tutup" @click="buka = false">&times;</button></div>
            <div class="mb !flex-col">
                @if ($jenis === 'tarif')
                    <select class="inp" x-model="tkp" @change="cari()" aria-label="Tingkat pelayanan">
                        <option value="10">Rawat Jalan (RJTP)</option>
                        <option value="20">Rawat Inap (RITP)</option>
                        <option value="50">Promotif</option>
                    </select>
                @elseif ($jenis === 'obat')
                    <div class="flex gap-2">
                        <input class="inp" x-model="q" placeholder="Nama obat DPHO, mis. paracetamol" aria-label="Kata kunci obat" @keydown.enter.prevent="cari()">
                        <button type="button" class="btn p nw" @click="cari()"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Cari di PCare</button>
                    </div>
                @endif
                <div class="muted" x-show="muat">Memuat referensi dari BPJS PCare…</div>
                <div class="alert r justify-start" x-show="galat" x-text="galat"></div>
                <div class="muted" x-show="baris && !baris.length">Tidak ada data referensi dari BPJS PCare.</div>
                <div class="max-h-[50vh] overflow-auto" x-show="baris?.length">
                    <table class="l">
                        <thead><tr><th>Kode</th><th>Nama</th><th>Keterangan</th><th>Status</th></tr></thead>
                        <tbody>
                            <template x-for="(r, i) in baris ?? []" :key="i">
                                <tr><td x-text="r.kode"></td><td x-text="r.nama"></td><td x-text="r.ket || '—'"></td>
                                    <td><span class="badge" :class="r.ada ? 'b-n' : 'b-g'" x-text="r.ada ? 'Sudah ada' : 'Baru'"></span></td></tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
            <form class="mf justify-end" method="POST" action="{{ route('bpjs.terapkan', $jenis) }}">
                @csrf
                <input type="hidden" name="q" :value="q">
                <input type="hidden" name="tkp" :value="tkp">
                <button type="button" class="btn" @click="buka = false"><i class="fa-solid fa-xmark" aria-hidden="true"></i> Tutup</button>
                <button type="submit" class="btn p" :disabled="!baris?.some((r) => !r.ada)"><i class="fa-solid fa-database" aria-hidden="true"></i> Terapkan ke Database</button>
            </form>
        </div>
    </div>
</div>
