<?php

namespace App\Support;

use App\Enums\TahapKunjungan;
use App\Models\Kunjungan;
use App\Models\LabTindakan;
use App\Models\Obat;
use App\Models\Pemeriksaan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Formulir 10-17 Permenkes 31/2019 yang dapat diturunkan dari data SIMPUS.
 * Setiap laporan dikembalikan sebagai ['judul', 'kolom', 'baris', 'catatan'] agar satu tampilan dipakai untuk semuanya.
 */
class LaporanProgram
{
    /** Kelompok umur Formulir 11-13: label => [hari minimum, hari maksimum]. */
    public const UMUR = ['0-7 hr' => [0, 7], '8-28 hr' => [8, 28], '1-11 bl' => [29, 364], '1-4 th' => [365, 1824], '5-9 th' => [1825, 3649], '10-14 th' => [3650, 5474], '15-19 th' => [5475, 7299], '20-44 th' => [7300, 16424], '45-59 th' => [16425, 21899], '>59 th' => [21900, 99999]];

    /** Penyakit menular potensi KLB untuk Formulir 17: nama => pola kode ICD-10. */
    public const POTENSI_KLB = ['Diare' => '/^A0[0-9]/', 'Tifoid' => '/^A01/', 'DBD/Dengue' => '/^A9[01]/', 'Malaria' => '/^B5[0-4]/', 'Campak' => '/^B05/', 'Difteri' => '/^A36/', 'Pertusis' => '/^A37/', 'Tetanus' => '/^A3[345]/', 'AFP (Polio)' => '/^(A80|G82)/', 'Leptospirosis' => '/^A27/', 'Hepatitis' => '/^B1[5-9]/', 'Chikungunya' => '/^A92\.0/'];

    private const TIDAK_DIHITUNG = [TahapKunjungan::Online->value, TahapKunjungan::Batal->value, TahapKunjungan::TidakHadir->value];

    /** @return array<string, string> kunci => judul */
    public static function daftar(): array
    {
        return [
            '10' => 'Formulir 10 — Pelayanan Puskesmas', '11' => 'Formulir 11 — Kesakitan Umum', '12' => 'Formulir 12 — Kesakitan Berdasarkan Gejala/Penyebab/Kondisi',
            '13' => 'Formulir 13 — Kesakitan Gigi dan Mulut', '14' => 'Formulir 14 — Kesakitan Terbanyak', '15' => 'Formulir 15 — Data Kematian',
            '16' => 'Formulir 16 — Pemakaian Obat (LPLPO)',
        ];
    }

    /** @return array<string, mixed> */
    public static function bulanan(string $kunci, string $bulan): array
    {
        $awal = Carbon::createFromFormat('!Y-m', $bulan);
        $data = match ($kunci) {
            '10' => self::pelayanan($awal),
            '11' => self::kesakitan($awal, fn (string $k) => ! self::gejala($k) && ! self::gigi($k), 'Kesakitan Umum'),
            '12' => self::kesakitan($awal, fn (string $k) => self::gejala($k), 'Kesakitan Berdasarkan Gejala, Penyebab Penyakit atau Kondisi Pasien'),
            '13' => self::kesakitan($awal, fn (string $k) => self::gigi($k), 'Kesakitan Gigi dan Mulut'),
            '14' => self::terbanyak($awal),
            '15' => self::kematian($awal),
            '16' => self::obat($awal),
        };

        return $data + ['periode' => $awal->locale('id')->translatedFormat('F Y')];
    }

    /** @return array<string, mixed> */
    public static function mingguan(int $tahun, int $minggu): array
    {
        $awal = Carbon::now()->setISODate($tahun, $minggu)->startOfWeek();
        $akhir = $awal->copy()->endOfWeek();
        $pem = self::pemeriksaan($awal, $akhir);
        $kolom = ['Penyakit', 'Kode ICD-10', 'Kasus (K)', 'Meninggal (M)'];
        $baris = [];

        foreach (self::POTENSI_KLB as $nama => $pola) {
            $k = $m = 0;
            foreach ($pem as $p) {
                foreach (self::primer($p) as $d) {
                    if (preg_match($pola, $d['kode'])) {
                        $k++;
                        $m += $p->status_pulang === 'Meninggal' ? 1 : 0;
                    }
                }
            }
            $baris[] = [$nama, trim($pola, '/^'), $k, $m];
        }
        $baris[] = ['Jumlah total kunjungan', '', $pem->count(), ''];
        $baris[] = ['Jumlah total meninggal', '', '', $pem->where('status_pulang', 'Meninggal')->count()];

        return ['judul' => 'Laporan Data Mingguan Penyakit Menular Potensi KLB', 'kolom' => $kolom, 'baris' => $baris,
            'periode' => "Minggu ke-{$minggu} tahun {$tahun} ({$awal->format('d/m/Y')} – {$akhir->format('d/m/Y')})",
            'catatan' => 'Formulir 17. Disampaikan paling lambat hari Selasa pada minggu berikutnya. Jenis penyakit mengikuti daftar yang ditetapkan Direktur Jenderal / Kepala Dinas Kesehatan; sesuaikan bila berbeda.'];
    }

    /** @return Collection<int, Pemeriksaan> */
    private static function pemeriksaan(Carbon $awal, Carbon $akhir): Collection
    {
        $ids = Kunjungan::query()->whereBetween('tanggal', [$awal->toDateString(), $akhir->toDateString()])
            ->whereNotIn('tahap', self::TIDAK_DIHITUNG)->whereNull('lab_permintaan')->pluck('id');

        return Pemeriksaan::query()->whereIn('kunjungan_id', $ids)->with(['kunjungan.pasien:id,jk,tgl_lahir', 'kunjungan.poli:id,nama'])->get();
    }

    /** @return list<array<string, mixed>> */
    private static function primer(Pemeriksaan $p): array
    {
        return array_values(array_filter((array) $p->diagnosa, fn ($d) => ($d['jenis'] ?? 'Primer') === 'Primer' && ! empty($d['kode'])));
    }

    private static function gejala(string $kode): bool
    {
        return (bool) preg_match('/^[RSTVWXYZ]/', $kode);
    }

    private static function gigi(string $kode): bool
    {
        return (bool) preg_match('/^K(0\d|1[0-4])/', $kode);
    }

    /**
     * Satu baris per diagnosa primer: kode, nama, jk, umur (hari), baru. Kasus baru = pasien belum pernah didiagnosa kode itu sebelumnya.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function kasus(Carbon $awal): Collection
    {
        $pem = self::pemeriksaan($awal->copy()->startOfMonth(), $awal->copy()->endOfMonth())->sortBy(fn ($p) => $p->kunjungan->tanggal);
        $pasienIds = $pem->pluck('pasien_id')->unique();
        $sudah = [];
        Pemeriksaan::query()->whereIn('pasien_id', $pasienIds)->whereHas('kunjungan', fn ($q) => $q->where('tanggal', '<', $awal->toDateString())->whereNotIn('tahap', self::TIDAK_DIHITUNG))
            ->get(['pasien_id', 'diagnosa'])->each(function ($p) use (&$sudah) {
                foreach (self::primer($p) as $d) {
                    $sudah["{$p->pasien_id}|{$d['kode']}"] = true;
                }
            });

        $hasil = collect();
        foreach ($pem as $p) {
            foreach (self::primer($p) as $d) {
                $kunci = "{$p->pasien_id}|{$d['kode']}";
                $pasien = $p->kunjungan->pasien;
                $hasil->push(['kode' => $d['kode'], 'nama' => $d['nama'] ?? '', 'jk' => $pasien->jk === 'L' ? 'L' : 'P',
                    'hari' => (int) Carbon::parse($pasien->tgl_lahir)->diffInDays(Carbon::parse($p->kunjungan->tanggal)), 'baru' => ! isset($sudah[$kunci]), 'poli' => $p->kunjungan->poli->nama ?? '']);
                $sudah[$kunci] = true;
            }
        }

        return $hasil;
    }

    private static function pita(int $hari): string
    {
        foreach (self::UMUR as $label => [$a, $b]) {
            if ($hari >= $a && $hari <= $b) {
                return $label;
            }
        }

        return '>59 th';
    }

    /** @return array<string, mixed> */
    private static function kesakitan(Carbon $awal, callable $saring, string $nama): array
    {
        $kolom = ['ICD-10', 'Jenis penyakit', ...array_keys(self::UMUR), 'Baru L', 'Baru P', 'Baru Jml', 'Lama L', 'Lama P', 'Lama Jml'];
        $baris = self::kasus($awal)->filter(fn ($r) => $saring($r['kode']))->groupBy('kode')->map(function (Collection $g, string $kode) {
            $baru = $g->where('baru', true);
            $lama = $g->where('baru', false);
            $pita = [];
            foreach (array_keys(self::UMUR) as $label) {
                $pita[] = $baru->filter(fn ($r) => self::pita($r['hari']) === $label)->count();
            }

            return [$kode, $g->first()['nama'], ...$pita, $baru->where('jk', 'L')->count(), $baru->where('jk', 'P')->count(), $baru->count(),
                $lama->where('jk', 'L')->count(), $lama->where('jk', 'P')->count(), $lama->count()];
        })->sortKeys()->values()->all();

        return ['judul' => "Laporan Bulanan {$nama}", 'kolom' => $kolom, 'baris' => $baris, 'jumlah' => true,
            'catatan' => 'Umur kelompok kasus baru dihitung saat kunjungan. Kasus baru = pasien belum pernah didiagnosa kode ICD-10 yang sama di puskesmas ini. Hanya diagnosa primer yang dihitung.'];
    }

    /** @return array<string, mixed> */
    private static function terbanyak(Carbon $awal): array
    {
        $baris = self::kasus($awal)->groupBy('kode')->map(fn (Collection $g, string $kode) => [$kode, $g->first()['nama'], $g->where('baru', true)->count(), $g->where('baru', false)->count(), $g->count()])
            ->sortByDesc(fn ($r) => $r[4])->take(10)->values()->map(fn ($r, $i) => [$i + 1, ...$r])->all();

        return ['judul' => 'Laporan Bulanan Kesakitan Terbanyak', 'kolom' => ['No', 'ICD-10', 'Jenis penyakit', 'Kasus baru', 'Kasus lama', 'Jumlah'], 'baris' => $baris, 'catatan' => 'Formulir 14. 10 penyakit terbanyak menurut diagnosa primer.'];
    }

    /** @return array<string, mixed> */
    private static function kematian(Carbon $awal): array
    {
        $baris = self::pemeriksaan($awal->copy()->startOfMonth(), $awal->copy()->endOfMonth())->where('status_pulang', 'Meninggal')->sortBy(fn ($p) => $p->kunjungan->tanggal)->values()->map(function ($p, $i) {
            $pasien = $p->kunjungan->pasien;
            $dx = self::primer($p)[0] ?? null;
            $th = (int) Carbon::parse($pasien->tgl_lahir)->diffInYears(Carbon::parse($p->kunjungan->tanggal));

            return [$i + 1, Carbon::parse($p->pulang_at ?? $p->kunjungan->tanggal)->format('d/m/Y'), "{$th} th / {$pasien->jk}", $p->kunjungan->poli->nama ?? '', $dx ? $dx['nama'] : '', $dx['kode'] ?? ''];
        })->all();

        return ['judul' => 'Laporan Bulanan Data Kematian di Puskesmas', 'kolom' => ['No', 'Tanggal meninggal', 'Umur / L-P', 'Tempat meninggal', 'Diagnosa sebab dasar', 'Kode ICD-10'], 'baris' => $baris, 'catatan' => 'Formulir 15. Dari pemeriksaan dengan status pulang "Meninggal".'];
    }

    /** @return array<string, mixed> */
    private static function obat(Carbon $awal): array
    {
        $pem = Pemeriksaan::query()->whereBetween('obat_diserahkan_at', [$awal->copy()->startOfMonth(), $awal->copy()->endOfMonth()->endOfDay()])->with('kunjungan:id,jaminan')->get(['id', 'kunjungan_id', 'resep']);
        $per = [];
        foreach ($pem as $p) {
            foreach ((array) $p->resep as $r) {
                $kode = (string) ($r['kode'] ?? $r['obat_id'] ?? '');
                $per[$kode] ??= ['nama' => $r['nama'] ?? $kode, 'qty' => 0, 'resep' => 0, 'umum' => 0, 'bpjs' => 0];
                $per[$kode]['qty'] += (int) ($r['qty'] ?? 0);
                $per[$kode]['resep']++;
                $per[$kode][$p->kunjungan->jaminan === 'BPJS' ? 'bpjs' : 'umum'] += (int) ($r['qty'] ?? 0);
            }
        }
        $satuan = Obat::query()->whereIn('kode', array_keys($per))->pluck('satuan_kecil', 'kode');
        ksort($per);
        $baris = [];
        $no = 0;
        foreach ($per as $kode => $r) {
            $baris[] = [++$no, $kode, $r['nama'], $satuan[$kode] ?? '', $r['qty'], $r['umum'], $r['bpjs'], $r['resep']];
        }

        return ['judul' => 'Laporan Bulanan Pemakaian Obat', 'kolom' => ['No', 'Kode', 'Nama obat', 'Satuan', 'Pemakaian', 'Umum', 'BPJS', 'Jumlah resep'], 'baris' => $baris,
            'catatan' => 'Formulir 16 (LPLPO), bagian pemakaian dan jumlah resep dari resep yang telah diserahkan farmasi. Stok awal, penerimaan, dan permintaan belum termasuk.'];
    }

    /** @return array<string, mixed> */
    private static function pelayanan(Carbon $awal): array
    {
        $a = $awal->copy()->startOfMonth();
        $z = $awal->copy()->endOfMonth();
        $pem = self::pemeriksaan($a, $z);
        $tgl = fn (Pemeriksaan $p) => Carbon::parse($p->kunjungan->tanggal);
        $pertama = Kunjungan::query()->whereIn('pasien_id', $pem->pluck('pasien_id')->unique())->whereNotIn('tahap', self::TIDAK_DIHITUNG)->whereNull('lab_permintaan')
            ->selectRaw('pasien_id, min(tanggal) as p')->groupBy('pasien_id')->pluck('p', 'pasien_id');
        // Kunjungan baru = kunjungan pertama pasien di puskesmas ini, dan jatuh pada bulan laporan.
        $baruIds = [];
        $terlihat = [];
        foreach ($pem->sortBy(fn ($p) => $p->kunjungan->tanggal) as $p) {
            if (! isset($terlihat[$p->pasien_id]) && Carbon::parse($pertama[$p->pasien_id] ?? '1900-01-01')->between($a, $z)) {
                $baruIds[$p->getKey()] = true;
            }
            $terlihat[$p->pasien_id] = true;
        }
        $baru = fn (Pemeriksaan $p) => isset($baruIds[$p->getKey()]);
        $dua = fn (Collection $c) => [$c->filter($baru)->count(), $c->reject($baru)->count()];
        $gigi = $pem->filter(fn ($p) => stripos($p->kunjungan->poli->nama ?? '', 'gigi') !== false);
        $rujuk = fn (string $s) => $dua($pem->where('status_pulang', $s));

        $lab = [];
        $kelompok = LabTindakan::query()->pluck('kelompok', 'kode');
        foreach (Pemeriksaan::query()->whereIn('kunjungan_id', Kunjungan::query()->whereBetween('tanggal', [$a->toDateString(), $z->toDateString()])->whereNotIn('tahap', self::TIDAK_DIHITUNG)->pluck('id'))->get(['lab_order']) as $p) {
            foreach ((array) $p->lab_order as $o) {
                $g = $kelompok[$o['kode'] ?? ''] ?? 'Lainnya';
                $lab[$g] = ($lab[$g] ?? 0) + 1;
            }
        }
        ksort($lab);
        $resep = $pem->filter(fn ($p) => ! empty($p->resep));
        $item = $resep->sum(fn ($p) => count((array) $p->resep));

        $baris = [['h', 'I. Kunjungan Puskesmas'],
            ['Jumlah kunjungan puskesmas (baru dan lama)', ...$dua($pem)],
            ['Jumlah kunjungan peserta JKN', ...$dua($pem->filter(fn ($p) => $p->kunjungan->jaminan === 'BPJS'))],
            ['Jumlah kunjungan peserta asuransi kesehatan lainnya', 0, 0],
            ['Jumlah penderita dirujuk ke FKRTL', ...$dua($pem->where('status_pulang', 'Rujuk Vertikal'))],
            ['Jumlah penderita dirujuk ke fasilitas tingkat pertama lain (horizontal)', ...$rujuk('Rujuk Horizontal')],
            ['h', 'II. Pelayanan Gigi dan Mulut'],
            ['Jumlah kunjungan poli gigi', ...$dua($gigi)],
            ['Jumlah kunjungan dengan diagnosa gigi/mulut (K00-K14)', ...$dua($pem->filter(fn ($p) => collect(self::primer($p))->contains(fn ($d) => self::gigi($d['kode']))))],
            ['h', 'III. Pelayanan Laboratorium (jumlah pemeriksaan)'],
            ...($lab === [] ? [['Belum ada pemeriksaan laboratorium', 0, '']] : collect($lab)->map(fn ($n, $g) => ["Pemeriksaan {$g}", $n, ''])->values()->all()),
            ['h', 'IV. Pelayanan Farmasi'],
            ['Jumlah resep rawat jalan', $resep->count(), ''],
            ['Jumlah item obat semua resep', $item, ''],
        ];
        return ['judul' => 'Laporan Bulanan Pelayanan Puskesmas', 'kolom' => ['Kegiatan', 'Baru', 'Lama'], 'baris' => $baris,
            'catatan' => 'Formulir 10. Bagian rawat inap, jaringan puskesmas, konseling, dan indikator obat rasional belum dicatat di SIMPUS. Baru/lama menurut kunjungan pertama pasien di puskesmas. Hanya pemeriksaan lab yang diorder lewat SIMPUS yang dihitung.'];
    }
}
