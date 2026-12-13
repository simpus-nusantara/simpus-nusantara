<?php

namespace App\Http\Controllers\Kasir;

use App\Enums\Peran;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Pembayaran;
use App\Models\TutupKasir;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Tutup kasir harian: rekap per cara bayar dan pencocokan uang tunai di laci. */
class TutupKasirController extends Controller
{
    public function index(Request $request): View
    {
        $zona = $request->user()->puskesmas->zona_waktu;
        $tanggal = $this->tanggal($request->query('tanggal'), now($zona)->toDateString());
        $kasir = $this->kasir($request, $request->query('kasir'));
        $tutup = TutupKasir::query()->where('tanggal', $tanggal)->where('user_id', $kasir->getKey())->first();

        return view('kasir.tutup', [
            'tanggal' => $tanggal, 'kasir' => $kasir, 'tutup' => $tutup, 'rekap' => $this->rekap($kasir, $tanggal),
            'pilihanKasir' => $request->user()->peran === Peran::Admin ? User::query()->where('puskesmas_id', $request->user()->puskesmas_id)->whereIn('peran', [Peran::Kasir->value, Peran::Admin->value])->where('aktif', true)->orderBy('nama')->get(['id', 'nama']) : collect(),
            'riwayat' => TutupKasir::query()->when($request->user()->peran !== Peran::Admin, fn ($q) => $q->where('user_id', $request->user()->getKey()))->orderByDesc('tanggal')->limit(15)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $isi = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'kasir' => ['nullable', 'uuid'],
            'tunai_fisik' => ['required', 'integer', 'min:0', 'max:9999999999'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ], ['tunai_fisik.required' => 'Isi jumlah uang tunai yang dihitung.', 'tunai_fisik.integer' => 'Uang tunai harus berupa angka.']);

        $zona = $request->user()->puskesmas->zona_waktu;
        abort_if($isi['tanggal'] > now($zona)->toDateString(), 422, 'Tanggal tidak boleh di masa depan.');
        $kasir = $this->kasir($request, $isi['kasir'] ?? null);

        $hasil = DB::transaction(function () use ($isi, $kasir, $zona): string {
            // Kunci baris kasir agar dua permintaan bersamaan tidak menutup kas dua kali.
            User::whereKey($kasir->getKey())->lockForUpdate()->first();

            if (TutupKasir::query()->where('tanggal', $isi['tanggal'])->where('user_id', $kasir->getKey())->exists()) {
                return 'sudah';
            }

            $r = $this->rekap($kasir, $isi['tanggal']);
            $tunai = (int) ($r['per_metode']['Tunai']['total'] ?? 0);
            $tutup = TutupKasir::create([
                'tanggal' => $isi['tanggal'], 'user_id' => $kasir->getKey(), 'kasir' => $kasir->nama,
                'jumlah_transaksi' => $r['jumlah'], 'jumlah_batal' => $r['batal'], 'total' => $r['total'], 'per_metode' => $r['per_metode'],
                'tunai_sistem' => $tunai, 'tunai_fisik' => (int) $isi['tunai_fisik'], 'selisih' => (int) $isi['tunai_fisik'] - $tunai,
                'catatan' => $isi['catatan'] ?? null, 'ditutup_at' => now($zona),
            ]);
            AuditLog::catat('tutup_kasir', 'Kasir', $kasir->username, detail: ['tanggal' => $isi['tanggal'], 'total' => $r['total'], 'selisih' => $tutup->selisih]);

            return 'ok';
        });

        return redirect()->route('kasir.tutup', array_filter(['tanggal' => $isi['tanggal'], 'kasir' => $kasir->is($request->user()) ? null : $kasir->getKey()]))
            ->with($hasil === 'ok' ? 'status' : 'galat', $hasil === 'ok' ? 'Kas ditutup.' : 'Kas pada tanggal ini sudah ditutup.');
    }

    /**
     * Kasir yang direkap: diri sendiri, atau kasir lain bila Admin.
     */
    private function kasir(Request $request, mixed $id): User
    {
        $saya = $request->user();

        if ($saya->peran === Peran::Admin && is_string($id) && $id !== '') {
            return User::query()->where('puskesmas_id', $saya->puskesmas_id)->findOrFail($id);
        }

        return $saya;
    }

    private function tanggal(mixed $nilai, string $awal): string
    {
        return is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) && strtotime($nilai) !== false ? $nilai : $awal;
    }

    /**
     * @return array{jumlah: int, batal: int, total: int, per_metode: array<string, array{jumlah: int, total: int}>}
     */
    private function rekap(User $kasir, string $tanggal): array
    {
        $semua = Pembayaran::query()->milikKasir($kasir)->whereDate('dibayar_at', $tanggal)->get(['metode', 'total', 'batal_at']);
        $aktif = $semua->whereNull('batal_at');
        $per = [];
        foreach (Pembayaran::METODE as $m) {
            $per[$m] = ['jumlah' => $aktif->where('metode', $m)->count(), 'total' => (int) $aktif->where('metode', $m)->sum('total')];
        }

        return ['jumlah' => $aktif->count(), 'batal' => $semua->count() - $aktif->count(), 'total' => (int) $aktif->sum('total'), 'per_metode' => $per];
    }
}
