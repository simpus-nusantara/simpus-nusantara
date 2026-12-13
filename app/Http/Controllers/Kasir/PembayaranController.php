<?php

namespace App\Http\Controllers\Kasir;

use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\NomorUrut;
use App\Models\Pembayaran;
use App\Models\Pemeriksaan;
use App\Models\TutupKasir;
use App\Models\Wilayah;
use App\Support\Terbilang;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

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

            if ($kunjungan->tahap !== TahapKunjungan::Kasir || Pembayaran::query()->aktif()->where('kunjungan_id', $id)->exists()) {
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
                'kasir_id' => $request->user()->getKey(),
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

    /** Halaman utama kasir: pasien yang menunggu bayar dan panel pembayarannya. */
    public function antrean(Request $request): View
    {
        $daftar = Kunjungan::query()->with('pasien', 'poli', 'nakes', 'pemeriksaan')
            ->where('tahap', TahapKunjungan::Kasir->value)->whereNull('lab_permintaan')->whereHas('pemeriksaan')
            ->orderBy('updated_at')->get();
        $dipilih = $daftar->firstWhere('id', $request->query('id')) ?? $daftar->first();
        $rincian = $dipilih?->pemeriksaan?->rincianTagihan() ?? [];
        $zona = $request->user()->puskesmas->zona_waktu;
        $hariIni = Pembayaran::query()->aktif()->whereDate('dibayar_at', now($zona)->toDateString());

        return view('kasir.antrean', [
            'daftar' => $daftar, 'dipilih' => $dipilih, 'rincian' => $rincian, 'total' => (int) array_sum(array_column($rincian, 'subtotal')),
            'metode' => Pembayaran::METODE, 'jumlahHariIni' => (clone $hariIni)->count(), 'totalHariIni' => (int) (clone $hariIni)->sum('total'),
        ]);
    }

    /** Riwayat kwitansi dengan filter tanggal, cara bayar, status, dan pencarian. */
    public function riwayat(Request $request): View
    {
        $zona = $request->user()->puskesmas->zona_waktu;
        $hariIni = now($zona)->toDateString();
        $tgl = fn (string $k, string $awal): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($k)) ? $request->query($k) : $awal;
        $dari = $request->has('dari') || $request->has('sampai') ? $tgl('dari', '') : $hariIni;
        $sampai = $request->has('dari') || $request->has('sampai') ? $tgl('sampai', '') : $hariIni;
        $metode = in_array($request->query('metode'), Pembayaran::METODE, true) ? $request->query('metode') : '';
        $status = in_array($request->query('status'), ['lunas', 'batal'], true) ? $request->query('status') : '';
        $q = $request->string('q')->trim()->toString();
        $pola = '%'.addcslashes($q, '%_\\').'%';
        $ukuran = in_array($request->integer('ukuran'), [5, 10, 25, 50, 100], true) ? $request->integer('ukuran') : 10;

        $dasar = fn () => Pembayaran::query()
            ->when($dari !== '', fn ($w) => $w->whereDate('dibayar_at', '>=', $dari))
            ->when($sampai !== '', fn ($w) => $w->whereDate('dibayar_at', '<=', $sampai))
            ->when($metode !== '', fn ($w) => $w->where('metode', $metode))
            ->when($status === 'lunas', fn ($w) => $w->whereNull('batal_at'))
            ->when($status === 'batal', fn ($w) => $w->whereNotNull('batal_at'))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('no_kwitansi', 'like', $pola)
                ->orWhereHas('pasien', fn ($p) => $p->where('nama', 'like', $pola)->orWhere('no_rm', 'like', $pola))));

        $ringkas = (clone $dasar())->aktif()->selectRaw('count(*) as n, coalesce(sum(total), 0) as total')->first();

        return view('kasir.riwayat', [
            'daftar' => $dasar()->with('pasien')->orderByDesc('dibayar_at')->paginate($ukuran)->withQueryString(),
            'dari' => $dari, 'sampai' => $sampai, 'metode' => $metode, 'status' => $status, 'q' => $q, 'ukuran' => $ukuran, 'metodeAda' => Pembayaran::METODE,
            'jumlah' => (int) $ringkas->n, 'total' => (int) $ringkas->total, 'bolehBatal' => $request->user()->peran === Peran::Admin,
        ]);
    }

    /** Membatalkan pembayaran (hanya Admin): kwitansi tetap tersimpan berstatus batal, kunjungan kembali ke antrean kasir. */
    public function batal(Request $request, string $id): RedirectResponse
    {
        abort_unless($request->user()->peran === Peran::Admin, 403);
        $isi = $request->validate(['alasan' => ['required', 'string', 'min:5', 'max:255']], ['alasan.required' => 'Alasan pembatalan wajib diisi.', 'alasan.min' => 'Alasan pembatalan minimal 5 karakter.']);

        $hasil = DB::transaction(function () use ($id, $isi, $request): string {
            $bayar = Pembayaran::lockForUpdate()->findOrFail($id);

            if ($bayar->batal_at) {
                return 'sudah';
            }

            $tanggal = $bayar->dibayar_at->toDateString();
            $ditutup = TutupKasir::query()->where('tanggal', $tanggal)->get()->contains(fn (TutupKasir $t) => $bayar->kasir_id ? $t->user_id === $bayar->kasir_id : $t->kasir === $bayar->kasir);

            if ($ditutup) {
                return 'ditutup';
            }

            $bayar->update(['batal_at' => now($request->user()->puskesmas->zona_waktu), 'batal_alasan' => $isi['alasan'], 'batal_oleh' => $request->user()->nama]);
            $kunjungan = Kunjungan::lockForUpdate()->find($bayar->kunjungan_id);
            $kunjungan?->tahap === TahapKunjungan::Selesai && $kunjungan->update(['tahap' => TahapKunjungan::Kasir]);
            AuditLog::catat('batal_bayar', 'Pembayaran', $bayar->no_kwitansi, detail: ['total' => $bayar->total, 'alasan' => $isi['alasan']]);

            return 'ok';
        });

        return match ($hasil) {
            'ok' => back()->with('status', 'Pembayaran dibatalkan. Kunjungan kembali ke antrean kasir.'),
            'ditutup' => back()->with('galat', 'Tidak bisa dibatalkan: kas pada tanggal itu sudah ditutup.'),
            default => back()->with('galat', 'Pembayaran ini sudah dibatalkan.'),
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
