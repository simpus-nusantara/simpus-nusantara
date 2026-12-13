<x-layouts.pemeriksaan title="Pemeriksaan — Antrean Dokter">
    <div class="cp"><span class="crumb">Klinis / <b>Antrean Pemeriksaan Hari Ini</b></span></div>
    <x-pesan />
    <main class="p-6">
        <div class="overflow-x-auto rounded-lg border border-[#D9DFE5] bg-white">
            <table class="w-full text-left text-[14px]">
                <thead class="bg-[#F8F9FA] text-[13px]">
                    <tr>@foreach (['No. Antrean', 'Pasien', 'No. RM', 'Poli', 'Dokter', 'Jaminan', 'Status', ''] as $h)<th class="border-b border-[#D9DFE5] px-4 py-3">{{ $h }}</th>@endforeach</tr>
                </thead>
                <tbody>
                    @forelse ($daftar as $k)
                        <tr class="border-b border-[#EEF0F2]">
                            <td class="px-4 py-3 font-bold">{{ $k->no_antrean }}</td>
                            <td class="px-4 py-3">{{ $k->pasien->nama }}</td>
                            <td class="px-4 py-3">{{ $k->pasien->no_rm }}</td>
                            <td class="px-4 py-3">{{ $k->poli->nama }}</td>
                            <td class="px-4 py-3">{{ $k->nakes?->nama ?? '—' }}</td>
                            <td class="px-4 py-3"><span class="badge {{ $k->jaminan === 'BPJS' ? 'b-b' : 'b-g' }}">{{ $k->jaminan }}</span></td>
                            <td class="px-4 py-3">{{ $k->tahap->label() }}</td>
                            <td class="px-4 py-3 text-right"><a class="btn sm p" href="{{ route('pemeriksaan.edit', $k->id) }}"><i class="fa-solid fa-stethoscope" aria-hidden="true"></i> Isi Pemeriksaan</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="muted p-9 text-center">Belum ada pasien yang menunggu dokter hari ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </main>
</x-layouts.pemeriksaan>
