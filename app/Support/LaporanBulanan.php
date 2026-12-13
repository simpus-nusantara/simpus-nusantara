<?php

namespace App\Support;

use App\Enums\TahapKunjungan;
use App\Models\Kunjungan;
use App\Models\Pembayaran;
use App\Models\Pemeriksaan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Rekap bulanan kegiatan puskesmas yang bisa dihitung langsung dari data SIMPUS (puskesmas aktif lewat global scope). */
class LaporanBulanan
{
    public const UMUR = ['< 1 th' => [0, 0], '1-4 th' => [1, 4], '5-14 th' => [5, 14], '15-24 th' => [15, 24], '25-44 th' => [25, 44], '45-59 th' => [45, 59], '≥ 60 th' => [60, 200]];

    /** @return array<string, mixed> */
    public static function hitung(string $bulan): array
    {
        $awal = Carbon::createFromFormat('!Y-m', $bulan);
        $akhir = $awal->copy()->endOfMonth();
        $tidakDihitung = [TahapKunjungan::Online->value, TahapKunjungan::Batal->value, TahapKunjungan::TidakHadir->value];

        $kunjungan = Kunjungan::query()
            ->with(['pasien:id,jk,tgl_lahir', 'poli:id,nama'])
            ->whereBetween('tanggal', [$awal->toDateString(), $akhir->toDateString()])
            ->whereNotIn('tahap', $tidakDihitung)
            ->get(['id', 'pasien_id', 'poli_id', 'tanggal', 'jaminan', 'lab_permintaan']);

        $poli = $kunjungan->whereNull('lab_permintaan');
        $lab = $kunjungan->whereNotNull('lab_permintaan');

        // Pasien baru: kunjungan pertamanya di puskesmas ini jatuh pada bulan yang dilaporkan.
        $pertama = Kunjungan::query()->whereIn('pasien_id', $poli->pluck('pasien_id')->unique())->whereNotIn('tahap', $tidakDihitung)
            ->whereNull('lab_permintaan')->groupBy('pasien_id')->select('pasien_id', DB::raw('min(tanggal) as pertama'))->pluck('pertama', 'pasien_id');
        $baru = $poli->filter(fn ($k) => Carbon::parse($pertama[$k->pasien_id] ?? '1900-01-01')->between($awal, $akhir))->pluck('pasien_id')->unique()->count();

        $perPoli = $poli->groupBy(fn ($k) => $k->poli->nama ?? '-')->map(fn ($g) => [
            'total' => $g->count(),
            'L' => $g->filter(fn ($k) => $k->pasien->jk === 'L')->count(),
            'P' => $g->filter(fn ($k) => $k->pasien->jk === 'P')->count(),
            'umum' => $g->where('jaminan', 'Umum')->count(),
            'bpjs' => $g->where('jaminan', 'BPJS')->count(),
        ])->sortKeys()->all();

        $umur = [];
        foreach (self::UMUR as $label => [$dari, $sampai]) {
            $umur[$label] = ['L' => 0, 'P' => 0];
        }
        foreach ($poli as $k) {
            $th = (int) Carbon::parse($k->pasien->tgl_lahir)->diffInYears(Carbon::parse($k->tanggal));
            foreach (self::UMUR as $label => [$dari, $sampai]) {
                if ($th >= $dari && $th <= $sampai) {
                    $umur[$label][$k->pasien->jk === 'L' ? 'L' : 'P']++;
                    break;
                }
            }
        }

        $harian = $poli->groupBy(fn ($k) => Carbon::parse($k->tanggal)->day)->map->count()->all();

        // Penyakit: diagnosa primer per pemeriksaan pada kunjungan yang dihitung.
        $penyakit = [];
        Pemeriksaan::query()->whereIn('kunjungan_id', $poli->pluck('id'))->with('kunjungan.pasien:id,jk')->get(['id', 'kunjungan_id', 'diagnosa'])
            ->each(function ($p) use (&$penyakit) {
                foreach ((array) $p->diagnosa as $d) {
                    if (($d['jenis'] ?? 'Primer') !== 'Primer' || empty($d['kode'])) {
                        continue;
                    }
                    $jk = $p->kunjungan->pasien->jk === 'L' ? 'L' : 'P';
                    $penyakit[$d['kode']] ??= ['kode' => $d['kode'], 'nama' => $d['nama'] ?? '', 'L' => 0, 'P' => 0];
                    $penyakit[$d['kode']][$jk]++;
                }
            });
        $penyakit = collect($penyakit)->map(fn ($r) => $r + ['total' => $r['L'] + $r['P']])->sortByDesc('total')->values();

        $obat = Pemeriksaan::query()->whereBetween('obat_diserahkan_at', [$awal->copy()->startOfDay(), $akhir->copy()->endOfDay()])->count();
        $bayar = Pembayaran::query()->aktif()->whereBetween('dibayar_at', [$awal->copy()->startOfDay(), $akhir->copy()->endOfDay()])->get(['metode', 'total']);

        return [
            'bulan' => $bulan,
            'periode' => $awal->locale('id')->translatedFormat('F Y'),
            'hari' => $awal->daysInMonth,
            'total' => $poli->count(),
            'pasien' => $poli->pluck('pasien_id')->unique()->count(),
            'baru' => $baru,
            'lama' => $poli->pluck('pasien_id')->unique()->count() - $baru,
            'laki' => $poli->filter(fn ($k) => $k->pasien->jk === 'L')->count(),
            'perempuan' => $poli->filter(fn ($k) => $k->pasien->jk === 'P')->count(),
            'umum' => $poli->where('jaminan', 'Umum')->count(),
            'bpjs' => $poli->where('jaminan', 'BPJS')->count(),
            'per_poli' => $perPoli,
            'umur' => $umur,
            'harian' => $harian,
            'penyakit' => $penyakit,
            'penunjang' => [
                'lab' => $lab->count(),
                'resep' => $obat,
                'pembayaran' => $bayar->count(),
                'pendapatan' => (int) $bayar->sum('total'),
                'per_metode' => $bayar->groupBy('metode')->map(fn ($g) => (int) $g->sum('total'))->sortKeys()->all(),
            ],
        ];
    }
}
