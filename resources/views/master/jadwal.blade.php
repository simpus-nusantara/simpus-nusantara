@php
    $kode = (string) $nakes->getAttribute('kode_bpjs');
    $info = [
        'Poli tugas' => $poliTugas, 'NIK' => $nakes->getAttribute('nik'), 'Kode BPJS' => $kode, 'IHS SatuSehat' => $nakes->getAttribute('ihs'),
        'No. STR' => $nakes->getAttribute('str'), 'STR berlaku s.d.' => $nakes->getAttribute('str_exp') ? \Illuminate\Support\Carbon::parse($nakes->getAttribute('str_exp'))->format('d-m-Y') : null,
        'No. SIP' => $nakes->getAttribute('sip'),
    ];
@endphp
<x-layouts.konfigurasi title="Detail & Jadwal">
    <div class="cp">
        <span class="crumb"><a href="{{ route('master.nakes.index') }}">Master Nakes</a> / <b>Detail &amp; Jadwal</b></span>
    </div>
    <main class="flex flex-wrap items-start gap-5 p-6"
        x-data="jadwal(@js(['jadwal' => array_values($jadwal), 'namaPoli' => $namaPoli, 'poliBaru' => $poliBaru, 'url' => route('master.nakes.jadwal', $nakes->id), 'hfis' => $kode !== '' && $bpjsAktif ? ['kode' => $kode, 'url' => route('bpjs.hfis')] : null]))">
        <section class="min-w-0 flex-[1_1_600px] rounded-[14px] border border-[#E3E8EE] bg-white px-[22px] py-5 shadow-[0_1px_2px_rgba(16,24,40,.04)]">
            <div class="flex flex-wrap items-center gap-3">
                <div>
                    <h3 class="m-0 text-[18px]">Jadwal Praktik</h3>
                    <div class="muted mt-0.5">
                        <span x-text="`${kelompok.length} poli · ${rows.length} sesi per minggu · kuota 0 = tanpa batas`"></span>
                        <span class="text-[#B42318]" x-show="galatHfis" x-cloak x-text="'· HFIS: ' + galatHfis"></span>
                    </div>
                </div>
                <div class="ml-auto flex flex-wrap gap-2">
                    <button type="submit" form="sinkron-hfis" class="btn" @disabled($kode === '') title="{{ $kode === '' ? 'Lengkapi Kode BPJS nakes terlebih dahulu' : 'Tarik & terapkan jadwal Senin–Minggu dari HFIS BPJS' }}"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i> Sinkronisasi BPJS</button>
                    <button type="button" class="btn p" @click="bukaModal()">+ Tambah Jadwal Poli</button>
                </div>
            </div>

            <div class="muted px-3 py-11 text-center" x-show="!kelompok.length">
                <div class="text-[34px]" aria-hidden="true">🗓️</div>
                <b class="my-1.5 block text-[#344054]">Belum ada jadwal praktik</b>
                Klik "Tambah Jadwal Poli" untuk menambahkan jadwal.
            </div>

            <template x-for="g in kelompok" :key="g.id">
                <div class="mt-[18px] overflow-hidden rounded-xl border border-l-4 border-[#E3E8EE]" :class="g.garis">
                    <div class="flex flex-wrap items-center gap-2.5 bg-[#F8FAFC] px-3.5 py-3">
                        <b class="text-[15px]" x-text="g.nama"></b>
                        <span class="rounded-full px-2.5 py-0.5 text-[12px] font-semibold" :class="g.lencana" x-text="`${g.sesi.length} sesi`"></span>
                        <span class="ml-auto flex gap-2">
                            <button type="button" class="btn sm" @click="tambahSesi(g)">+ Sesi</button>
                            <button type="button" class="btn sm d" :aria-label="`Hapus jadwal ${g.nama}`" @click="hapusPoli(g.id)">Hapus Poli</button>
                        </span>
                    </div>
                    <div class="px-3.5 pt-1.5 pb-2.5">
                        <template x-for="s in g.sesi" :key="s.kunci">
                            <div class="flex flex-wrap items-center gap-2.5 border-0 border-t border-dashed border-[#E3E8EE] py-2">
                                <select class="inp !w-[120px] font-semibold" x-model.number="s.hari" @change="ubah(() => {})" :aria-label="`Hari sesi ${g.nama}`">
                                    <template x-for="(h, k) in HARI" :key="h"><option :value="k + 1" x-text="h" :selected="s.hari === k + 1"></option></template>
                                </select>
                                <input class="inp !w-[122px]" type="time" x-model="s.mulai" @change="ubah(() => {})" :aria-label="`Jam mulai ${HARI[s.hari - 1]} ${g.nama}`">
                                <span class="muted">–</span>
                                <input class="inp !w-[122px]" type="time" x-model="s.selesai" @change="ubah(() => {})" :aria-label="`Jam selesai ${HARI[s.hari - 1]} ${g.nama}`">
                                <span class="ml-1.5 flex items-center gap-1.5">
                                    <span class="muted">Kuota</span>
                                    <input class="inp !w-[78px]" type="number" min="0" max="999" placeholder="0" :value="s.kuota" @change="kuota(s, $event.target.value)" :aria-label="`Kuota ${HARI[s.hari - 1]} ${g.nama}`">
                                </span>
                                <template x-if="tanda(s)"><span class="badge" :class="tanda(s)[0]" x-text="tanda(s)[1]"></span></template>
                                <button type="button" class="btn sm d ml-auto" :aria-label="`Hapus sesi ${HARI[s.hari - 1]} ${g.nama}`" @click="hapus(s)">Hapus</button>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
            <form id="sinkron-hfis" method="POST" action="{{ route('bpjs.hfis.terapkan') }}">
                @csrf
                <input type="hidden" name="nakes" value="{{ $nakes->id }}">
            </form>
        </section>

        <aside class="sticky top-4 max-w-full flex-[0_0_340px] overflow-hidden rounded-[14px] border border-[#E3E8EE] bg-white shadow-[0_1px_2px_rgba(16,24,40,.04)]">
            <div class="h-[84px] bg-gradient-to-br from-[#15803D] to-[#4CAF6E]"></div>
            <div class="-mt-[52px] px-[22px] pb-5 text-center">
                <div class="mx-auto size-[108px] overflow-hidden rounded-full border-4 border-solid border-white bg-white shadow-[0_2px_8px_rgba(16,24,40,.18)]">
                    <x-dokter-foto class="size-[100px]" />
                </div>
                <h2 class="mt-3 mb-1.5 text-[20px]">{{ $nakes->nama }}</h2>
                <div class="flex flex-wrap justify-center gap-1.5">
                    <span class="badge b-b">{{ $nakes->getAttribute('profesi') }}</span>
                    <span class="badge {{ $nakes->getAttribute('arsip') ? 'b-n' : 'b-g' }}">{{ $nakes->getAttribute('arsip') ? 'Nonaktif' : 'Aktif' }}</span>
                </div>
                <div class="mt-4 text-left">
                    @foreach ($info as $k => $v)
                        <div class="flex justify-between gap-4 border-0 border-t border-solid border-[#E3E8EE] py-[11px]">
                            <span class="muted shrink-0">{{ $k }}</span>
                            <span class="text-right font-semibold [overflow-wrap:anywhere]">{{ $v ?: '—' }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </aside>

        <div class="fixed top-[76px] right-5 z-50 flex max-w-[380px] items-start gap-2.5 rounded-[10px] px-4 py-3 font-semibold text-white shadow-[0_8px_24px_rgba(16,24,40,.25)]"
            :class="{ 'bg-[#067647]': toast?.jenis === 'ok', 'bg-[#B42318]': toast?.jenis === 'galat', 'bg-[#475467]': toast?.jenis === 'tunggu' }"
            x-show="toast" x-cloak :role="toast?.jenis === 'galat' ? 'alert' : 'status'">
            <span aria-hidden="true" x-text="{ ok: '✓', galat: '!', tunggu: '…' }[toast?.jenis]"></span>
            <span class="flex-1" x-text="toast?.teks"></span>
            <button type="button" class="cursor-pointer border-0 bg-transparent text-white" aria-label="Tutup notifikasi" x-show="toast?.jenis === 'galat'" @click="toast = null">&times;</button>
        </div>

        <div class="ov !fixed z-40" x-show="modal" x-cloak @keydown.escape.window="modal = false">
            <div class="mod" role="dialog" aria-modal="true" aria-label="Tambah jadwal poli">
                <div class="mh"><span>Tambah Jadwal Poli</span><button type="button" class="btn sm" aria-label="Tutup" @click="modal = false">&times;</button></div>
                <div class="mb !flex-col !flex-nowrap gap-2.5">
                    <label for="poli-baru">Poli</label>
                    <select id="poli-baru" x-ref="poliBaru"></select>
                    <p class="muted m-0">Jadwal bawaan: Senin sampai Minggu, pukul 08:00–17:00. Jam dan kuota bisa diubah setelahnya.</p>
                    <div role="alert" class="text-[#B42318]" x-show="galatModal" x-text="galatModal"></div>
                </div>
                <div class="mf justify-end">
                    <button type="button" class="btn" @click="modal = false">Batal</button>
                    <button type="button" class="btn p" :disabled="sibuk" @click="tambahPoli()" x-text="sibuk ? 'Menyimpan…' : 'Simpan'">Simpan</button>
                </div>
            </div>
        </div>
    </main>
    <x-notifikasi />
</x-layouts.konfigurasi>
