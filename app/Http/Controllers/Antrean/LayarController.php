<?php

namespace App\Http\Controllers\Antrean;

use App\Enums\TahapKunjungan;
use App\Events\PanggilanAntrean;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuaraPanggilanRequest;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\Poli;
use App\Models\Puskesmas;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Layar ruang tunggu dibuka tanpa login lewat tautan bertoken per puskesmas.
 * Data pasien yang tampil hanya nama pasien yang dipanggil; antrean lain hanya berupa nomor dan jumlah.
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

        if (! $puskesmas->anjungan_token) {
            $puskesmas->forceFill(['anjungan_token' => Str::random(40)])->save();
        }

        return view('layar.pengaturan', [
            'tautan' => route('layar', $puskesmas->layar_token),
            'anjungan' => route('anjungan', $puskesmas->anjungan_token),
            'suara' => $puskesmas->getAttribute('suara_panggilan') ?? 'keduanya',
        ]);
    }

    public function suara(SuaraPanggilanRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $request->user()?->puskesmas->forceFill($request->validated())->save();
            AuditLog::catat('ubah', 'Suara Panggilan Antrean', detail: $request->validated());
        });

        return redirect()->route('modul.display')->with('status', 'Pengaturan suara panggilan disimpan.');
    }

    public function gantiAnjungan(Request $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $request->user()?->puskesmas->forceFill(['anjungan_token' => Str::random(40)])->save();
            AuditLog::catat('ubah', 'Tautan Anjungan Mandiri');
        });

        return redirect()->route('modul.display')->with('status', 'Tautan anjungan baru dibuat. Tautan lama tidak berlaku lagi.');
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
        $reverb = config('broadcasting.default') === 'reverb' ? config('broadcasting.connections.reverb') : null;

        return view('layar.tampil', [
            'puskesmas' => $this->puskesmas($token),
            'token' => $token,
            // Hanya kunci publik yang dikirim ke peramban, bukan rahasianya.
            'reverb' => $reverb ? [...$reverb['browser'], 'key' => $reverb['key'], 'saluran' => PanggilanAntrean::saluran($token)] : null,
        ]);
    }

    public function data(string $token): JsonResponse
    {
        $puskesmas = $this->puskesmas($token);
        $kolom = ['id', 'pasien_id', 'poli_id', 'no_antrean', 'tahap', 'dipanggil_at', 'dipanggil_loket_at'];
        $hari = Kunjungan::where('tanggal', now($puskesmas->zona_waktu)->toDateString())->orderByDesc('dipanggil_at')->get($kolom);
        $poli = Poli::where('arsip', false)->where('jenis', 'Pelayanan')->orderBy('nama')->get(['id', 'nama', 'jenis_poli']);
        // Farmasi dan kasir punya waktu panggil sendiri.
        $loket = [TahapKunjungan::Farmasi, TahapKunjungan::Kasir];
        $waktu = fn (Kunjungan $k) => in_array($k->tahap, $loket, true) ? $k->dipanggil_loket_at : $k->dipanggil_at;
        // Panggilan 90 detik terakhir, apa pun tanggal kunjungannya: petugas juga bisa memanggil dari daftar tanggal lain.
        // Sesudahnya yang tetap tampil hanya yang berstatus dipanggil hari ini.
        $batas = now()->subSeconds(90);
        $baru = Kunjungan::where(fn ($w) => $w
            ->where(fn ($a) => $a->where('dipanggil_at', '>', $batas)
                ->whereIn('tahap', [TahapKunjungan::Terdaftar, TahapKunjungan::Asesmen, TahapKunjungan::Menunggu, TahapKunjungan::Dipanggil, TahapKunjungan::Diperiksa]))
            ->orWhere(fn ($b) => $b->where('dipanggil_loket_at', '>', $batas)->whereIn('tahap', $loket)))
            ->get($kolom)->sortByDesc($waktu)->values();
        $terakhir = $baru->first() ?? $hari->firstWhere('tahap', TahapKunjungan::Dipanggil);
        // Nama pasien hanya diambil untuk antrean yang sedang dipanggil.
        (new Collection([...$baru, ...($terakhir ? [$terakhir] : [])]))->load('pasien:id,nama');

        $panggilan = fn (Kunjungan $k): array => [
            'nomor' => $k->no_antrean,
            'nama' => $k->pasien->nama,
            'poli' => in_array($k->tahap, $loket, true) ? ucfirst($k->tahap->value) : $poli->firstWhere('id', $k->getAttribute('poli_id'))?->getAttribute('nama'),
            // Berganti tiap kali nomor dipanggil (juga panggilan ulang), dipakai layar untuk membacakan.
            'waktu' => $waktu($k)?->timestamp,
        ];

        return response()->json([
            // Dikirim di sini agar perubahan pengaturan berlaku tanpa memuat ulang layar.
            'suara' => $puskesmas->suaraDiLayar(),
            'dipanggil' => $terakhir ? $panggilan($terakhir) : null,
            // Urut dari yang paling lama, agar layar membacakannya bergiliran.
            'panggilan' => $baru->reverse()->values()->map($panggilan),
            // Kartu Poli Sehat tidak ditampilkan; panggilannya (bila ada) tetap muncul di atas.
            'poli' => $poli->reject(fn (Poli $p) => $p->getAttribute('jenis_poli') === 'Poli Sehat')->values()->map(fn (Poli $p) => [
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
