<div x-data="hfis(@js(route('bpjs.hfis')), @js(now(auth()->user()->puskesmas->zona_waktu)->toDateString()))" @jadwal-hfis.window="cari()">
    <div class="ov !fixed z-40 !px-6" x-show="buka" x-cloak @keydown.escape.window="buka = false">
        <div class="mod !w-full !max-w-none" role="dialog" aria-modal="true" aria-label="Jadwal HFIS">
            <div class="mh">Jadwal HFIS<button type="button" class="btn sm" aria-label="Tutup" @click="buka = false">&times;</button></div>
            <div class="mb !flex-col !flex-nowrap">
                <div class="flex w-full flex-col items-center gap-4 py-8" x-show="muat" aria-live="polite">
                    <div class="relative flex size-28 items-center justify-center">
                        <span class="absolute inset-0 rounded-full border-4 border-solid border-[#E6EAEE] border-t-utama motion-safe:animate-spin" aria-hidden="true"></span>
                        <img class="size-16 object-contain motion-safe:animate-pulse" src="{{ asset('img/bpjs.png') }}" alt="Logo BPJS Kesehatan">
                    </div>
                    <div class="text-[15px] font-semibold motion-safe:animate-pulse">Sedang Menarik Jadwal HFIS ...</div>
                </div>
                <div class="alert r justify-start" role="alert" x-show="galat" x-text="galat"></div>
                <div x-show="sesi" class="flex flex-col gap-3">
                    <nav class="tbar !flex-wrap !px-0" role="tablist">
                        <template x-for="(h, i) in hari" :key="h.iso">
                            <button type="button" role="tab" class="tb" :class="tab === i && 'on'" :aria-selected="tab === i" @click="tab = i" x-text="h.label"></button>
                        </template>
                    </nav>
                    <div class="overflow-x-auto">
                        <table class="l w-full min-w-[720px]">
                            <thead><tr><template x-for="p in poli" :key="p.id"><th class="uppercase" x-text="p.nama"></th></template></tr></thead>
                            <tbody>
                                <tr class="align-top">
                                    <template x-for="p in poli" :key="p.id">
                                        <td>
                                            <template x-for="(s, i) in dokter(p.id)" :key="i"><div x-text="`${s.nama_dokter} - ${s.mulai}-${s.selesai} [ ${s.kuota} ]`"></div></template>
                                            <span class="muted" x-show="!dokter(p.id).length">—</span>
                                        </td>
                                    </template>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <form class="mf justify-end" method="POST" action="{{ route('bpjs.hfis.terapkan') }}">
                @csrf
                <input type="hidden" name="tanggal" :value="hari[0].iso">
                <button type="submit" class="btn p" :disabled="!sesi?.length"><i class="fa-solid fa-calendar-days mr-1.5" aria-hidden="true"></i> Sinkronisasi Jadwal HFIS</button>
                <button type="button" class="btn" @click="buka = false"><i class="fa-solid fa-xmark mr-1.5" aria-hidden="true"></i> Tutup</button>
            </form>
        </div>
    </div>
</div>
