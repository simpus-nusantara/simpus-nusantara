<?php

namespace App\SatuSehat\Builder;

use App\Models\Kunjungan;

/** Menyusun payload FHIR Condition untuk diagnosa ICD-10. */
class ConditionBuilder
{
    /**
     * @param  array{kode: string, nama: string, jenis?: string}  $diag
     * @return array<string, mixed>
     */
    public static function diagnosis(
        Kunjungan $kunjungan,
        string $encounterId,
        string $patientIhs,
        array $diag,
    ): array {
        $pasienNama = (string) $kunjungan->pasien->getAttribute('nama');

        return [
            'resourceType' => 'Condition',
            'clinicalStatus' => [
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/condition-clinical',
                    'code' => 'active',
                    'display' => 'Active',
                ]],
            ],
            'category' => [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/condition-category',
                    'code' => 'encounter-diagnosis',
                    'display' => 'Encounter Diagnosis',
                ]],
            ]],
            'code' => [
                'coding' => [[
                    'system' => 'http://hl7.org/fhir/sid/icd-10',
                    'code' => $diag['kode'],
                    'display' => $diag['nama'],
                ]],
            ],
            'subject' => [
                'reference' => "Patient/{$patientIhs}",
                'display' => $pasienNama,
            ],
            'encounter' => [
                'reference' => "Encounter/{$encounterId}",
                'display' => "Kunjungan {$pasienNama}",
            ],
        ];
    }
}
