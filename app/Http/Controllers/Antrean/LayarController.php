<?php

namespace App\Http\Controllers\Antrean;

use App\Enums\TahapKunjungan;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\Poli;
use App\Models\Puskesmas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Layar ruang tunggu dibuka tanpa login lewat tautan bertoken per puskesmas.
 * Hanya nomor antrean yang ditampilkan, tanpa data pasien.
 */
class LayarController extends Controller
{
    public function pengaturan(Request $request): View
    {
        $puskesmas = $request->user()?->puskesmas;
        abort_if($puskesmas === null, 403);

        if (! $puskesmas->layar_token) {
            $puskesmas->forceFill(['layar_token' => Str::random(40)])->save();
        }

        return view('layar.pengaturan', ['tautan' => route('layar', $puskesmas->layar_token)]);
    }

    public function ganti(Request $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $request->user()?->puskesmas->forceFill(['layar_token' => Str::random(40)])->save();
            AuditLog::catat('ubah', 'Tautan Layar Antrean');
        });

        return redirect()->route('modul.display')->with('status', 'Tautan baru dibuat. Tautan lama tidak berlaku lagi.');
    }

    public function tampil(string $token): View
    {
        return view('layar.tampil', ['puskesmas' => $this->puskesmas($token), 'token' => $token]);
    }

    public function data(string $token): JsonResponse
    {
        $puskesmas = $this->puskesmas($token);
        $hari = Kunjungan::where('tanggal', now($puskesmas->zona_waktu)->toDateString())
            ->orderByDesc('dipanggil_at')->get(['poli_id', 'no_antrean', 'tahap', 'dipanggil_at']);
        $poli = Poli::where('arsip', false)->where('jenis', 'Pelayanan')->orderBy('nama')->get(['id', 'nama']);
        // Panggilan manual dari loket tampil selama 90 detik; selain itu yang terakhir berstatus dipanggil.
        $manual = $hari->filter(fn (Kunjungan $k) => $k->dipanggil_at !== null && $k->dipanggil_at->gt(now()->subSeconds(90))
            && in_array($k->tahap, [TahapKunjungan::Terdaftar, TahapKunjungan::Asesmen, TahapKunjungan::Menunggu, TahapKunjungan::Dipanggil, TahapKunjungan::Diperiksa], true))->first();
        $terakhir = $manual ?? $hari->firstWhere('tahap', TahapKunjungan::Dipanggil);

        return response()->json([
            'dipanggil' => $terakhir ? [
                'nomor' => $terakhir->no_antrean,
                'poli' => $poli->firstWhere('id', $terakhir->getAttribute('poli_id'))?->getAttribute('nama'),
                // Berganti tiap kali nomor dipanggil (juga panggilan ulang), dipakai layar untuk membacakan.
                'waktu' => $terakhir->dipanggil_at?->timestamp,
            ] : null,
            'poli' => $poli->map(fn (Poli $p) => [
                'nama' => $p->getAttribute('nama'),
                'sedang' => $hari->where('poli_id', $p->getKey())
                    ->whereIn('tahap', [TahapKunjungan::Dipanggil, TahapKunjungan::Diperiksa])->first()?->no_antrean,
                'menunggu' => $hari->where('poli_id', $p->getKey())->where('tahap', TahapKunjungan::Menunggu)->count(),
            ]),
        ]);
    }

    private function puskesmas(string $token): Puskesmas
    {
        $puskesmas = Puskesmas::where('layar_token', $token)->firstOrFail();
        // Tanpa login, puskesmas aktif ditentukan oleh token.
        Context::add('puskesmas_id', $puskesmas->getKey());

        return $puskesmas;
    }
}
