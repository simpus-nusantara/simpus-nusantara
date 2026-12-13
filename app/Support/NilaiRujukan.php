<?php

namespace App\Support;

/**
 * Menandai hasil lab terhadap nilai rujukan teks, mis. "L: 13,0–17,0; P: 12,0–15,0", "< 200", atau "Negatif".
 * Hanya menandai bila pasti; rujukan yang tidak dikenali tidak ditandai.
 */
class NilaiRujukan
{
    public const TINGGI = 'H';

    public const RENDAH = 'L';

    public const ABNORMAL = 'A';

    private const KUALITATIF = ['negatif', 'non-reaktif', 'tidak terdeteksi'];

    /** @param  string|null  $jk  'L' atau 'P' */
    public static function tandai(?string $rujukan, ?string $hasil, ?string $jk = null): ?string
    {
        $hasil = trim((string) $hasil);
        $rujukan = self::pilih($rujukan, $jk);

        if ($rujukan === null || $hasil === '') {
            return null;
        }

        if (in_array(mb_strtolower($rujukan), self::KUALITATIF, true)) {
            return mb_strtolower($hasil) === mb_strtolower($rujukan) ? null : self::ABNORMAL;
        }

        $nilai = self::angka($hasil);

        if ($nilai === null) {
            return null;
        }

        if (preg_match('/^<\s*=?\s*([\d.,]+)$/u', $rujukan, $m) && ($batas = self::angka($m[1])) !== null) {
            return $nilai >= $batas ? self::TINGGI : null;
        }

        if (preg_match('/^>\s*=?\s*([\d.,]+)$/u', $rujukan, $m) && ($batas = self::angka($m[1])) !== null) {
            return $nilai <= $batas ? self::RENDAH : null;
        }

        if (preg_match('/^([\d.,]+)\s*[–-]\s*([\d.,]+)$/u', $rujukan, $m) && ($a = self::angka($m[1])) !== null && ($b = self::angka($m[2])) !== null) {
            return $nilai < $a ? self::RENDAH : ($nilai > $b ? self::TINGGI : null);
        }

        return null;
    }

    public static function label(?string $tanda): string
    {
        return match ($tanda) {
            self::TINGGI => 'Tinggi',
            self::RENDAH => 'Rendah',
            self::ABNORMAL => 'Abnormal',
            default => '',
        };
    }

    /** Pilih bagian rujukan yang berlaku untuk jenis kelamin pasien. */
    private static function pilih(?string $rujukan, ?string $jk): ?string
    {
        $rujukan = trim((string) $rujukan);

        if ($rujukan === '') {
            return null;
        }

        $bagian = array_map('trim', explode(';', $rujukan));

        foreach ($bagian as $b) {
            if (preg_match('/^([LP]):\s*(.+)$/u', $b, $m)) {
                if ($m[1] === $jk) {
                    return trim($m[2]);
                }

                continue;
            }

            return $b;
        }

        // Rujukan khusus jenis kelamin tetapi jenis kelamin pasien tidak diketahui: tidak ditandai.
        return null;
    }

    /** "13,5" dan "13.5" desimal; "4.000" dan "150.000" pemisah ribuan. */
    private static function angka(string $teks): ?float
    {
        $teks = trim($teks);

        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $teks)) {
            $teks = str_replace('.', '', $teks);
        }

        $teks = str_replace(',', '.', $teks);

        return is_numeric($teks) ? (float) $teks : null;
    }
}
