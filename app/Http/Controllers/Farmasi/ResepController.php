<?php

namespace App\Http\Controllers\Farmasi;

use App\Enums\TahapKunjungan;
use App\Http\Controllers\Controller;
use App\Jobs\KirimSatuSehatJob;
use App\Models\AuditLog;
use App\Models\Gudang;
use App\Models\GudangItem;
use App\Models\Kunjungan;
use App\Models\Nakes;
use App\Models\Pemeriksaan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Resep masuk dari pemeriksaan dokter: serahkan obat dan potong stok gudang. */
class ResepController extends Controller
{
    public function index(Request $request): View
    {
        $daftar = Pemeriksaan::with('kunjungan.pasien', 'kunjungan.poli')
            ->whereJsonLength('resep', '>', 0)
            ->where(fn ($w) => $w
                ->whereHas('kunjungan', fn ($k) => $k->where('tahap', TahapKunjungan::Farmasi->value))
                ->orWhere('obat_diserahkan_at', '>=', today()))
            ->orderByRaw('obat_diserahkan_at is not null')->orderBy('created_at')
            ->get();

        return view('farmasi.resep', [
            'daftar' => $daftar,
            'dipilih' => $daftar->firstWhere('id', $request->query('id')) ?? $daftar->first(),
        ]);
    }

    public function serahkan(string $id): RedirectResponse
    {
        $hasil = DB::transaction(function () use ($id): string {
            $pemeriksaan = Pemeriksaan::lockForUpdate()->findOrFail($id);
            $kunjungan = Kunjungan::lockForUpdate()->findOrFail($pemeriksaan->getAttribute('kunjungan_id'));

            if ($pemeriksaan->getAttribute('obat_diserahkan_at') || $kunjungan->tahap !== TahapKunjungan::Farmasi) {
                return 'berubah';
            }

            // Stok dipotong dari gudang yang terhubung ke poli, atau gudang aktif pertama.
            $gudang = $kunjungan->poli->getAttribute('gudang_id') ?? Gudang::query()->where('arsip', false)->orderBy('created_at')->value('id');
            $kurang = 0;

            foreach ($pemeriksaan->getAttribute('resep') as $item) {
                $stok = $gudang ? GudangItem::query()->where('gudang_id', $gudang)->where('obat_id', $item['obat_id'])->lockForUpdate()->first() : null;

                if ($stok) {
                    $kurang += (int) $stok->getAttribute('stok') < $item['qty'] ? 1 : 0;
                    $stok->update(['stok' => max(0, (int) $stok->getAttribute('stok') - (int) $item['qty'])]);
                }
            }

            $tahap = $pemeriksaan->tahapSetelahLayanan((string) $kunjungan->jaminan);
            $petugasId = auth()->user()?->nama ? Nakes::query()->where('nama', auth()->user()->nama)->value('id') : null;
            $pemeriksaan->update(['obat_diserahkan_at' => now(), 'petugas_farmasi_id' => $petugasId]);
            $kunjungan->update(['tahap' => $tahap]);
            AuditLog::catat('serah_obat', 'Resep', (string) $pemeriksaan->getKey(), detail: ['tahap' => $tahap->value, 'stok_kurang' => $kurang, 'tagihan' => $pemeriksaan->tagihan()]);
            KirimSatuSehatJob::jadwalkan($kunjungan);

            return $tahap->value;
        });

        return $hasil !== 'berubah'
            ? back()->with('status', 'Obat diserahkan. Stok gudang diperbarui.'.($hasil === TahapKunjungan::Kasir->value ? ' Pasien diteruskan ke kasir.' : ' Kunjungan selesai.'))
            : back()->with('galat', 'Resep ini sudah diserahkan atau statusnya berubah.');
    }
}
