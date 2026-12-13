<?php

namespace App\Http\Controllers\Master;

use App\Bpjs\BpjsException;
use App\Bpjs\Hfis;
use App\Bpjs\Referensi;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Nakes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Referensi PCare dan jadwal HFIS untuk data master. */
class BpjsController extends Controller
{
    public function referensi(Request $request, string $jenis): JsonResponse
    {
        return response()->json(['baris' => Referensi::ambil($jenis, ...$this->saringan($request))]);
    }

    public function terapkan(Request $request, string $jenis): RedirectResponse
    {
        [$q, $tkp] = $this->saringan($request);

        [$baru, $lewat] = DB::transaction(function () use ($jenis, $q, $tkp): array {
            [$baru, $lewat] = Referensi::terapkan($jenis, $q, $tkp);
            AuditLog::catat('buat', 'Referensi PCare', detail: ['jenis' => $jenis, 'baru' => $baru, 'dilewati' => $lewat]);

            return [$baru, $lewat];
        });

        return back()->with('status', "Selesai: {$baru} data baru ditambahkan, {$lewat} sudah ada/dilewati.");
    }

    public function hfis(Request $request): JsonResponse
    {
        return response()->json([
            'poli' => Hfis::poli()->map(fn ($p) => ['id' => (string) $p->getKey(), 'nama' => $p->getAttribute('nama')])->values(),
            'sesi' => Hfis::pekan($this->tanggal($request)),
        ]);
    }

    public function hfisTerapkan(Request $request): RedirectResponse
    {
        $nakes = $request->filled('nakes') ? Nakes::findOrFail($request->string('nakes')->toString()) : null;

        if ($nakes && ! $nakes->getAttribute('kode_bpjs')) {
            throw new BpjsException('Nakes ini belum memiliki Kode BPJS.');
        }

        [$sesi, $lewat] = DB::transaction(function () use ($request, $nakes): array {
            [$sesi, $lewat] = Hfis::terapkan($this->tanggal($request), $nakes);
            AuditLog::catat('ubah', 'Jadwal HFIS', $nakes ? (string) $nakes->getKey() : null, detail: ['sesi' => $sesi, 'dilewati' => $lewat]);

            return [$sesi, $lewat];
        });

        return back()->with('status', $sesi
            ? "Sinkronisasi HFIS selesai: {$sesi} sesi diterapkan, {$lewat} dilewati (dokter belum ada di Master Nakes)."
            : 'Tidak ada jadwal HFIS yang cocok pada pekan ini.');
    }

    /** @return array{0: string, 1: string} */
    private function saringan(Request $request): array
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:60'], 'tkp' => ['nullable', 'in:10,20,50']]);

        return [(string) ($data['q'] ?? ''), (string) ($data['tkp'] ?? '10')];
    }

    private function tanggal(Request $request): Carbon
    {
        $data = $request->validate(['tanggal' => ['nullable', 'date_format:Y-m-d']]);

        return Carbon::parse($data['tanggal'] ?? now($request->user()?->puskesmas->zona_waktu)->toDateString());
    }
}
