<?php

namespace App\Http\Controllers\Master;

use App\Bpjs\Hfis;
use App\Http\Controllers\Controller;
use App\Http\Requests\JadwalRequest;
use App\Models\AuditLog;
use App\Models\Integrasi;
use App\Models\Nakes;
use App\Models\NakesJadwal;
use App\Models\Poli;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Jadwal praktik mingguan; disimpan utuh (ganti semua) dalam satu transaksi. */
class JadwalController extends Controller
{
    public function edit(string $id): View
    {
        $nakes = Nakes::findOrFail($id);
        $jadwal = $nakes->jadwal()->orderBy('hari')->orderBy('mulai')->get(['poli_id', 'hari', 'mulai', 'selesai', 'kuota']);
        $semua = Poli::query()->orderBy('nama')->get();

        return view('master.jadwal', [
            'nakes' => $nakes,
            'poliTugas' => $nakes->getAttribute('poli_id') ? $semua->firstWhere('id', $nakes->getAttribute('poli_id'))?->getAttribute('nama') : null,
            'bpjsAktif' => (Integrasi::untuk('bpjs')->pengaturan['status'] ?? '') === 'Aktif',
            'jadwal' => old('jadwal', $jadwal->toArray()),
            // Nama poli untuk semua jadwal, termasuk poli yang kini diarsipkan.
            'namaPoli' => $semua->pluck('nama', 'id'),
            // Pilihan poli baru: poli layanan aktif yang bukan unit sehat/kunjungan.
            'poliBaru' => $semua->where('arsip', false)
                ->reject(fn (Poli $p) => $p->getAttribute('jenis_poli') === 'Poli Sehat'
                    || in_array($p->getAttribute('bpjs'), ['998', '999'], true)
                    || Str::contains(mb_strtoupper((string) $p->getAttribute('nama')), Hfis::BUKAN_POLI_DOKTER))
                ->map(fn (Poli $p) => ['id' => (string) $p->getKey(), 'nama' => $p->getAttribute('nama').($p->getAttribute('bpjs') ? " ({$p->getAttribute('bpjs')})" : '')])
                ->values(),
        ]);
    }

    public function update(JadwalRequest $request, string $id): RedirectResponse|JsonResponse
    {
        $nakes = Nakes::findOrFail($id);
        $sesi = $request->validated('jadwal') ?? [];

        DB::transaction(function () use ($nakes, $sesi) {
            $nakes->jadwal()->delete();

            foreach ($sesi as $s) {
                NakesJadwal::create([...$s, 'nakes_id' => $nakes->id]);
            }

            AuditLog::catat('ubah', 'Jadwal Nakes', (string) $nakes->getKey(), detail: ['sesi' => count($sesi)]);
        });

        if ($request->expectsJson()) {
            return response()->json(['jadwal' => $nakes->jadwal()->orderBy('hari')->orderBy('mulai')->get(['poli_id', 'hari', 'mulai', 'selesai', 'kuota'])]);
        }

        return redirect()->route('master.nakes.jadwal', $nakes->id)->with('status', 'Jadwal tersimpan.');
    }
}
