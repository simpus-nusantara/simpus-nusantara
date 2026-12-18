<?php

namespace App\Http\Controllers\Master;

use App\Bpjs\BpjsClient;
use App\Bpjs\BpjsException;
use App\Bpjs\Pcare\PengirimPcare;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BpjsPengiriman;
use App\Models\Kunjungan;
use App\Models\Puskesmas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Context;
use Illuminate\View\View;

/** Pemantauan pengiriman PCare / Antrean FKTP dan kirim ulang per kunjungan. */
class BpjsMonitoringController extends Controller
{
    public function index(Request $request): View
    {
        $zona = (string) ($request->user()?->puskesmas->zona_waktu ?: config('app.timezone', 'Asia/Jakarta'));
        $tgl = fn (string $kunci, string $baku): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->string($kunci)->toString()) ? $request->string($kunci)->toString() : $baku;
        $dari = $tgl('dari', now($zona)->subDays(7)->toDateString());
        $sampai = $tgl('sampai', now($zona)->toDateString());
        $status = $request->string('status')->toString();
        $tahap = $request->string('tahap')->toString();

        // Kolom waktu disimpan dalam zona waktu aplikasi; rentang tanggal puskesmas diubah ke zona itu.
        $rentang = [Carbon::parse($dari, $zona)->startOfDay()->setTimezone(config('app.timezone')), Carbon::parse($sampai, $zona)->endOfDay()->setTimezone(config('app.timezone'))];

        $ringkas = BpjsPengiriman::query()->whereBetween('updated_at', $rentang)
            ->selectRaw('tahap, status, count(*) as total')->groupBy('tahap', 'status')->get()
            ->groupBy('tahap')->map(fn ($g) => $g->pluck('total', 'status'));

        return view('konfigurasi.bpjs-monitoring', [
            'dari' => $dari,
            'sampai' => $sampai,
            'status' => $status,
            'tahap' => $tahap,
            'zona' => $zona,
            'ringkas' => $ringkas,
            'jumlahGagal' => BpjsPengiriman::where('status', BpjsPengiriman::GAGAL)->count(),
            'daftar' => BpjsPengiriman::with('kunjungan.pasien', 'kunjungan.poli')->whereBetween('updated_at', $rentang)
                ->when(in_array($status, [BpjsPengiriman::TERKIRIM, BpjsPengiriman::GAGAL, BpjsPengiriman::DILEWATI], true), fn ($q) => $q->where('status', $status))
                ->when(in_array($tahap, BpjsPengiriman::TAHAP, true), fn ($q) => $q->where('tahap', $tahap))
                ->latest('updated_at')->paginate(25)->withQueryString(),
        ]);
    }

    /** Jalankan ulang seluruh langkah kunjungan yang belum terkirim, langsung (bukan lewat antrean kerja). */
    public function kirimKunjungan(string $id): RedirectResponse
    {
        $kunjungan = Kunjungan::findOrFail($id);

        try {
            $pengirim = new PengirimPcare(BpjsClient::buat(), Puskesmas::find(Context::get('puskesmas_id'))?->telepon);
        } catch (BpjsException $e) {
            return back()->with('galat', $e->getMessage());
        }

        $hasil = $pengirim->kirim($kunjungan);
        AuditLog::catat('kirim', 'BPJS PCare', (string) $kunjungan->getKey(), detail: $hasil);

        return back()->with(
            $hasil['gagal'] > 0 ? 'galat' : 'status',
            "Kirim ulang selesai: {$hasil['terkirim']} terkirim, {$hasil['gagal']} gagal, {$hasil['dilewati']} dilewati.",
        );
    }
}
