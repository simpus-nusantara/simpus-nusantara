<?php

namespace App\SatuSehat\Builder;

use App\Models\Kunjungan;

/** Menyusun payload FHIR Procedure dari tindakan klinis (ICD-9-CM). */
class ProcedureBuilder
{
    /**
     * @param  array<string, mixed>  $tindakan
     * @return array<string, mixed>
     */
    public static function buat(
        Kunjungan $kunjungan,
        string $encounterId,
        string $patientIhs,
        string $performerIhs,
        string $performerNama,
        array $tindakan,
        string $icd9,
        string $icd9Nama,
        ?string $alasanIcd10,
        ?string $alasanNama,
        string $mulaiIso,
        string $selesaiIso,
    ): array {
        $pasienNama = (string) $kunjungan->pasien->getAttribute('nama');

        $payload = [
            'resourceType' => 'Procedure',
            'status' => 'completed',
            'category' => [
                'coding' => [[
                    'system' => 'http://snomed.info/sct',
                    'code' => '103693007',
                    'display' => 'Diagnostic procedure',
                ]],
                'text' => 'Diagnostic procedure',
            ],
            'code' => [
                'coding' => [[
                    'system' => 'http://hl7.org/fhir/sid/icd-9-cm',
                    'code' => $icd9,
                    'display' => $icd9Nama !== '' ? $icd9Nama : (string) ($tindakan['nama'] ?? $icd9),
                ]],
            ],
            'subject' => [
                'reference' => "Patient/{$patientIhs}",
                'display' => $pasienNama,
            ],
            'encounter' => [
                'reference' => "Encounter/{$encounterId}",
                'display' => "Tindakan {$tindakan['nama']} untuk {$pasienNama}",
            ],
            'performedPeriod' => [
                'start' => $mulaiIso,
                'end' => $selesaiIso,
            ],
            'performer' => [[
                'actor' => [
                    'reference' => "Practitioner/{$performerIhs}",
                    'display' => $performerNama,
                ],
            ]],
            'note' => [[
                'text' => (string) ($tindakan['nama'] ?? $icd9Nama),
            ]],
        ];

        if ($alasanIcd10 !== null && $alasanIcd10 !== '') {
            $payload['reasonCode'] = [[
                'coding' => [[
                    'system' => 'http://hl7.org/fhir/sid/icd-10',
                    'code' => $alasanIcd10,
                    'display' => $alasanNama ?: $alasanIcd10,
                ]],
            ]];
        }

        return $payload;
    }
}
