<?php

namespace App\SatuSehat;

use Illuminate\Support\Carbon;

/** Kamus terminologi standar SatuSehat (LOINC, SNOMED CT, UCUM, Kemkes, HL7). */
class Terminologi
{
    /** @var array<string, array{kode: string, display: string, unit: string, ucum: string}> */
    public const TTV_LOINC = [
        'suhu' => ['kode' => '8310-5', 'display' => 'Body temperature', 'unit' => 'Cel', 'ucum' => 'Cel'],
        'sistole' => ['kode' => '8480-6', 'display' => 'Systolic blood pressure', 'unit' => 'mm[Hg]', 'ucum' => 'mm[Hg]'],
        'diastole' => ['kode' => '8462-4', 'display' => 'Diastolic blood pressure', 'unit' => 'mm[Hg]', 'ucum' => 'mm[Hg]'],
        'heart_rate' => ['kode' => '8867-4', 'display' => 'Heart rate', 'unit' => 'beats/minute', 'ucum' => '/min'],
        'respiratory_rate' => ['kode' => '9279-1', 'display' => 'Respiratory rate', 'unit' => 'breaths/minute', 'ucum' => '/min'],
        'saturasi_oksigen' => ['kode' => '59408-5', 'display' => 'Oxygen saturation in Arterial blood by Pulse oximetry', 'unit' => '%', 'ucum' => '%'],
        'tinggi_badan' => ['kode' => '8302-2', 'display' => 'Body height', 'unit' => 'cm', 'ucum' => 'cm'],
        'berat_badan' => ['kode' => '29463-7', 'display' => 'Body weight', 'unit' => 'kg', 'ucum' => 'kg'],
        'lingkar_perut' => ['kode' => '8280-0', 'display' => 'Waist Circumference at umbilicus by Tape measure', 'unit' => 'cm', 'ucum' => 'cm'],
    ];

    /** @var array<string, array{kode: string, display: string}> */
    public const KESADARAN_SNOMED = [
        'Compos mentis' => ['kode' => '248234008', 'display' => 'Mentally alert'],
        'Apatis' => ['kode' => '271782001', 'display' => 'Drowsy'],
        'Delirium' => ['kode' => '2776000', 'display' => 'Delirium'],
        'Somnolen' => ['kode' => '271782001', 'display' => 'Drowsy'],
        'Sopor' => ['kode' => '89458003', 'display' => 'Stupor'],
        'Koma' => ['kode' => '371632003', 'display' => 'Coma'],
    ];

    /** @var array<string, array{kode: string, display: string}> */
    public const STATUS_PULANG = [
        'Berobat Jalan' => ['kode' => 'home', 'display' => 'Home'],
        'Rujuk Vertikal' => ['kode' => 'other-hcf', 'display' => 'Other healthcare facility'],
        'Rujuk Horizontal' => ['kode' => 'other-hcf', 'display' => 'Other healthcare facility'],
        'Rujuk Atas Permintaan (APS)' => ['kode' => 'aadvice', 'display' => 'Left against advice'],
        'Meninggal' => ['kode' => 'exp', 'display' => 'Expired'],
    ];

    /** @var array<string, array{kode: string, display: string}> */
    public const PROGNOSA_SNOMED = [
        'Sanam (Sembuh)' => ['kode' => '170968001', 'display' => 'Prognosis good'],
        'Bonam (Baik)' => ['kode' => '170968001', 'display' => 'Prognosis good'],
        'Malam (Buruk/Jelek)' => ['kode' => '170969009', 'display' => 'Prognosis bad'],
        'Dubia ad Sanam (Tidak tentu/Ragu-ragu, Sembuh)' => ['kode' => '170970005', 'display' => 'Prognosis uncertain'],
        'Dubia ad Bonam (Tidak tentu/Ragu-ragu, Baik)' => ['kode' => '170970005', 'display' => 'Prognosis uncertain'],
        'Dubia ad Malam (Tidak tentu/Ragu-ragu, Buruk/Jelek)' => ['kode' => '170970005', 'display' => 'Prognosis uncertain'],
    ];

    /** @var array<string, array{kode: string, display: string}> */
    public const SPESIMEN_SNOMED = [
        'darah edta' => ['kode' => '119297000', 'display' => 'Blood specimen'],
        'darah vena' => ['kode' => '122555007', 'display' => 'Venous blood specimen'],
        'darah kapiler' => ['kode' => '122554006', 'display' => 'Capillary blood specimen'],
        'serum' => ['kode' => '119364003', 'display' => 'Serum specimen'],
        'urin sewaktu' => ['kode' => '122575003', 'display' => 'Urine specimen'],
        'urin pagi' => ['kode' => '122575003', 'display' => 'Urine specimen'],
        'sputum' => ['kode' => '119334006', 'display' => 'Sputum specimen'],
        'swab / sekret' => ['kode' => '257261003', 'display' => 'Swab'],
        'kerokan kulit' => ['kode' => '119344008', 'display' => 'Specimen from skin'],
        'feses' => ['kode' => '119339001', 'display' => 'Stool specimen'],
    ];

    /** @var array<string, array{kemkes_kode: string, kemkes_nama: string, hl7_kode: string}> */
    public const SEDIAAN_OBAT = [
        'tablet' => ['kemkes_kode' => 'BS066', 'kemkes_nama' => 'Tablet', 'hl7_kode' => 'TAB'],
        'kaplet' => ['kemkes_kode' => 'BS023', 'kemkes_nama' => 'Kaplet', 'hl7_kode' => 'TAB'],
        'kapsul' => ['kemkes_kode' => 'BS019', 'kemkes_nama' => 'Kapsul', 'hl7_kode' => 'CAP'],
        'sirup' => ['kemkes_kode' => 'BS055', 'kemkes_nama' => 'Sirup', 'hl7_kode' => 'SYR'],
        'suspensi' => ['kemkes_kode' => 'BS060', 'kemkes_nama' => 'Suspensi', 'hl7_kode' => 'SUSP'],
        'salep' => ['kemkes_kode' => 'BS046', 'kemkes_nama' => 'Salep', 'hl7_kode' => 'OINT'],
        'krim' => ['kemkes_kode' => 'BS028', 'kemkes_nama' => 'Krim', 'hl7_kode' => 'CRM'],
        'tetes' => ['kemkes_kode' => 'BS068', 'kemkes_nama' => 'Tetes', 'hl7_kode' => 'SOL'],
        'injeksi' => ['kemkes_kode' => 'BS014', 'kemkes_nama' => 'Injeksi', 'hl7_kode' => 'INJ'],
        'suppositoria' => ['kemkes_kode' => 'BS059', 'kemkes_nama' => 'Suppositoria', 'hl7_kode' => 'SUPP'],
        'inhaler' => ['kemkes_kode' => 'BS013', 'kemkes_nama' => 'Inhalasi', 'hl7_kode' => 'AER'],
    ];

    /** @return array{kode: string, display: string} */
    public static function spesimen(?string $nama): array
    {
        $kunci = mb_strtolower(trim((string) $nama));

        return self::SPESIMEN_SNOMED[$kunci] ?? ['kode' => '123038009', 'display' => 'Specimen'];
    }

    /** @return array{kemkes_kode: string, kemkes_nama: string, hl7_kode: string} */
    public static function sediaanObat(?string $sediaan): array
    {
        $teks = mb_strtolower(trim((string) $sediaan));

        foreach (self::SEDIAAN_OBAT as $kata => $info) {
            if ($teks !== '' && str_contains($teks, $kata)) {
                return $info;
            }
        }

        return self::SEDIAAN_OBAT['tablet'];
    }

    /**
     * Ekstrak frekuensi dan dosis dari teks aturan pakai (mis. "3 x 1", "2x2 tab").
     *
     * @return array{frekuensi: int, periode: int, unit_periode: string, dosis: float}
     */
    public static function uraiAturanPakai(string $aturan): array
    {
        if (preg_match('/(\d+)\s*[x×]\s*(\d+(?:[.,]\d+)?)/i', $aturan, $m) === 1) {
            $frek = max(1, (int) $m[1]);
            $dosis = max(0.25, (float) str_replace(',', '.', $m[2]));

            return ['frekuensi' => $frek, 'periode' => 1, 'unit_periode' => 'd', 'dosis' => $dosis];
        }

        return ['frekuensi' => 1, 'periode' => 1, 'unit_periode' => 'd', 'dosis' => 1.0];
    }

    public static function waktuIso(mixed $waktu, ?string $zona = null): string
    {
        $tz = $zona ?: (string) config('app.timezone', 'Asia/Jakarta');

        return Carbon::parse($waktu)->timezone($tz)->toIso8601String();
    }
}
