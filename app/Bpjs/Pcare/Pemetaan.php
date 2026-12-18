<?php

namespace App\Bpjs\Pcare;

use App\Models\Pemeriksaan;

/** Pemetaan isian SIMPUS ke kode referensi PCare. */
class Pemetaan
{
    /**
     * Status pulang pelayanan RJTP (kdTkp 10). Kode ini mengikuti yang dipakai produksi KlikSimpus
     * (3 = berobat jalan, 4 = rujuk vertikal); 0 dan 9 harus dicocokkan dengan referensi
     * `statuspulang/rawatInap/false` PCare di Development sebelum dipakai di Production.
     */
    private const STATUS_PULANG = ['Berobat Jalan' => '3', 'Rujuk Vertikal' => '4', 'Rujuk Horizontal' => '6', 'Rujuk Atas Permintaan (APS)' => 'A', 'Meninggal' => '1'];

    private const KESADARAN = ['compos mentis' => '01', 'apatis' => '01', 'delirium' => '02', 'somnolen' => '02', 'somnolence' => '02', 'sopor' => '03', 'koma' => '04'];

    public static function statusPulang(?string $status, string $kdTkp = '10'): string
    {
        $kode = self::STATUS_PULANG[(string) $status] ?? '3';

        // Rawat inap tidak mengenal "berobat jalan"; kliksimpus memaksanya menjadi 0 (sembuh).
        return $kdTkp === '20' && $kode === '3' ? '0' : $kode;
    }

    public static function kesadaran(?string $nilai): string
    {
        return self::KESADARAN[mb_strtolower(trim((string) $nilai))] ?? '01';
    }

    /** Urutan Pemeriksaan::PROGNOSA sama dengan kode referensi 01–06. */
    public static function prognosa(?string $nilai): string
    {
        $i = array_search($nilai, Pemeriksaan::PROGNOSA, true);

        return $i === false ? '01' : sprintf('%02d', $i + 1);
    }

    /**
     * "3 x 1" menjadi [3, 1]: signa1 = frekuensi per hari, signa2 = jumlah per pemberian.
     *
     * @return array{0: int, 1: int}
     */
    public static function signa(?string $aturan): array
    {
        return preg_match('/(\d+)\s*[x×]\s*(\d+)/iu', (string) $aturan, $m) ? [max(1, (int) $m[1]), max(1, (int) $m[2])] : [1, 1];
    }

    /** Teks bebas PCare: tanpa karakter kontrol, spasi dirapatkan, dan minimal $min karakter. */
    public static function teks(?string $nilai, int $min = 0, string $isi = '-'): string
    {
        $bersih = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\x00-\x1F]/u', ' ', (string) $nilai)));

        return $min > 0 && mb_strlen($bersih) < $min ? str_pad($bersih, $min, $isi) : $bersih;
    }
}
