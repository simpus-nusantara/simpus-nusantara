<?php

namespace App\Http\Controllers\Kasir;

use App\Enums\TahapKunjungan;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\NomorUrut;
use App\Models\Pembayaran;
use App\Models\Pemeriksaan;
use App\Models\Wilayah;
use App\Support\Terbilang;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;

/** Pembayaran kunjungan yang menunggu kasir, dan kwitansinya. */
class PembayaranController extends Controller
{
    public function bayar(Request $request, string $id): RedirectResponse
    {
        $isi = $request->validate([
            'metode' => ['required', Rule::in(Pembayaran::METODE)],
            'dibayar' => ['nullable', 'integer', 'min:0', 'max:999999999'],
        ], ['metode.required' => 'Pilih cara bayar.', 'metode.in' => 'Cara bayar tidak dikenal.']);

        $hasil = DB::transaction(function () use ($isi, $id, $request): Pembayaran|string {
            $kunjungan = Kunjungan::lockForUpdate()->findOrFail($id);

            if ($kunjungan->tahap !== TahapKunjungan::Kasir || Pembayaran::query()->where('kunjungan_id', $id)->exists()) {
                return 'berubah';
            }

            $pemeriksaan = Pemeriksaan::query()->where('kunjungan_id', $id)->firstOrFail();
            $rincian = $pemeriksaan->rincianTagihan();
            $total = (int) array_sum(array_column($rincian, 'subtotal'));

            if ($total <= 0) {
                return 'kosong';
            }

            // Non-tunai dibayar pas; tunai boleh lebih dan menghasilkan kembalian, tetapi tidak boleh kurang.
            $dibayar = $isi['metode'] === 'Tunai' ? (int) ($isi['dibayar'] ?? 0) : $total;

            if ($dibayar < $total) {
                return 'kurang';
            }

            $tanggal = now($request->user()->puskesmas->zona_waktu);
            $bayar = Pembayaran::create([
                'kunjungan_id' => $kunjungan->getKey(),
                'pasien_id' => $kunjungan->getAttribute('pasien_id'),
                'no_kwitansi' => sprintf('KW-%s-%03d', $tanggal->format('Ymd'), NomorUrut::ambil('kwitansi:'.$tanggal->format('Y-m-d'))),
                'total' => $total,
                'metode' => $isi['metode'],
                'dibayar' => $dibayar,
                'kembalian' => $dibayar - $total,
                'rincian' => $rincian,
                'kasir' => $request->user()->nama,
                'dibayar_at' => $tanggal,
            ]);
            $kunjungan->update(['tahap' => TahapKunjungan::Selesai]);
            AuditLog::catat('bayar', 'Kunjungan', (string) $kunjungan->getKey(), detail: ['no_kwitansi' => $bayar->no_kwitansi, 'total' => $total, 'metode' => $isi['metode']]);

            return $bayar;
        });

        return match (true) {
            $hasil instanceof Pembayaran => redirect()->route('kasir.kwitansi', $hasil->getKey())->with('status', 'Pembayaran tercatat.'),
            $hasil === 'kurang' => back()->with('galat', 'Uang yang diterima kurang dari total tagihan.'),
            $hasil === 'kosong' => back()->with('galat', 'Kunjungan ini tidak punya tagihan.'),
            default => back()->with('galat', 'Kunjungan ini sudah dibayar atau tidak lagi menunggu kasir.'),
        };
    }

    /** Kwitansi siap cetak (A4, langsung membuka dialog cetak). */
    public function kwitansi(Request $request, string $id): View
    {
        $bayar = Pembayaran::with('pasien', 'kunjungan.poli', 'kunjungan.nakes', 'kunjungan.registrasi')->findOrFail($id);
        $puskesmas = $request->user()->puskesmas;

        return view('kasir.kwitansi', [
            'bayar' => $bayar, 'pasien' => $bayar->pasien, 'kunjungan' => $bayar->kunjungan, 'puskesmas' => $puskesmas,
            'wilayah' => Wilayah::lengkap($puskesmas->wilayah_kode), 'terbilang' => Terbilang::rupiah($bayar->total),
            'dicetak' => now($puskesmas->zona_waktu)->format('d M Y H:i'),
        ]);
    }
}
