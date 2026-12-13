<?php

namespace App\SatuSehat\Builder;

use App\Models\Asesmen;
use App\Models\Kunjungan;
use App\SatuSehat\Terminologi;

/** Menyusun payload FHIR Observation untuk Tanda-Tanda Vital (TTV) dan hasil Laboratorium. */
class ObservationBuilder
{
    /** @return array<string, mixed>|null */
    public static function ttv(
        Kunjungan $kunjungan,
        Asesmen $asesmen,
        string $encounterId,
        string $patientIhs,
        string $performerIhs,
        string $kolom,
        string $zona,
    ): ?array {
        $nilai = $asesmen->getAttribute($kolom);

        if ($nilai === null || $nilai === '') {
            return null;
        }

        $waktuIso = Terminologi::waktuIso($asesmen->getAttribute('updated_at') ?? $asesmen->getAttribute('created_at') ?? now(), $zona);
        $dasar = [
            'resourceType' => 'Observation',
            'status' => 'final',
            'category' => [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/observation-category',
                    'code' => 'vital-signs',
                    'display' => 'Vital Signs',
                ]],
            ]],
            'subject' => ['reference' => "Patient/{$patientIhs}"],
            'performer' => [['reference' => "Practitioner/{$performerIhs}"]],
            'encounter' => ['reference' => "Encounter/{$encounterId}"],
            'effectiveDateTime' => $waktuIso,
            'issued' => $waktuIso,
        ];

        if ($kolom === 'kesadaran') {
            $snomed = Terminologi::KESADARAN_SNOMED[(string) $nilai] ?? null;

            if ($snomed === null) {
                return null;
            }

            return $dasar + [
                'code' => [
                    'coding' => [[
                        'system' => 'http://loinc.org',
                        'code' => '67775-7',
                        'display' => 'Level of responsiveness',
                    ]],
                ],
                'valueCodeableConcept' => [
                    'coding' => [[
                        'system' => 'http://snomed.info/sct',
                        'code' => $snomed['kode'],
                        'display' => $snomed['display'],
                    ]],
                    'text' => (string) $nilai,
                ],
            ];
        }

        $loinc = Terminologi::TTV_LOINC[$kolom] ?? null;

        if ($loinc === null || ! is_numeric($nilai)) {
            return null;
        }

        return $dasar + [
            'code' => [
                'coding' => [[
                    'system' => 'http://loinc.org',
                    'code' => $loinc['kode'],
                    'display' => $loinc['display'],
                ]],
            ],
            'valueQuantity' => [
                'value' => (float) $nilai,
                'unit' => $loinc['unit'],
                'system' => 'http://unitsofmeasure.org',
                'code' => $loinc['ucum'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $param
     * @return array<string, mixed>
     */
    public static function lab(
        string $orgId,
        Kunjungan $kunjungan,
        string $encounterId,
        string $patientIhs,
        string $performerIhs,
        string $serviceRequestId,
        string $specimenId,
        array $param,
        string $loincKode,
        string $waktuIso,
        string $subKunci,
    ): array {
        $nama = (string) ($param['nama'] ?? 'Hasil Laboratorium');
        $hasilRaw = trim((string) ($param['hasil'] ?? ''));
        $satuan = trim((string) ($param['satuan'] ?? ''));
        $angka = str_replace(',', '.', $hasilRaw);

        $payload = [
            'resourceType' => 'Observation',
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/observation/{$orgId}",
                'value' => "{$kunjungan->getKey()}-{$subKunci}",
            ]],
            'status' => 'final',
            'category' => [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/observation-category',
                    'code' => 'laboratory',
                    'display' => 'Laboratory',
                ]],
            ]],
            'code' => [
                'coding' => [[
                    'system' => 'http://loinc.org',
                    'code' => $loincKode,
                    'display' => $nama,
                ]],
            ],
            'subject' => ['reference' => "Patient/{$patientIhs}"],
            'encounter' => ['reference' => "Encounter/{$encounterId}"],
            'effectiveDateTime' => $waktuIso,
            'issued' => $waktuIso,
            'performer' => [
                ['reference' => "Practitioner/{$performerIhs}"],
                ['reference' => "Organization/{$orgId}"],
            ],
            'basedOn' => [['reference' => "ServiceRequest/{$serviceRequestId}"]],
            'specimen' => ['reference' => "Specimen/{$specimenId}"],
        ];

        if (is_numeric($angka) && $satuan !== '') {
            $payload['valueQuantity'] = [
                'value' => (float) $angka,
                'unit' => $satuan,
                'system' => 'http://unitsofmeasure.org',
                'code' => self::ucum($satuan),
            ];
        } else {
            $payload['valueString'] = $hasilRaw;
        }

        $flag = (string) ($param['flag'] ?? $param['tanda'] ?? '');
        if (in_array($flag, ['H', 'L'], true)) {
            $payload['interpretation'] = [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/v3-ObservationInterpretation',
                    'code' => $flag,
                    'display' => $flag === 'H' ? 'High' : 'Low',
                ]],
            ]];
        }

        return $payload;
    }

    /** Ubah satuan lazim (µL, juta/µL, 10^3/µL) menjadi kode UCUM yang valid. */
    private static function ucum(string $satuan): string
    {
        $s = str_replace(['µ', 'μ'], 'u', $satuan);
        $s = str_replace(['10^3', '10^6', '10^9'], ['10*3', '10*6', '10*9'], $s);
        $s = preg_replace('/^juta\//i', '10*6/', $s) ?? $s;
        $s = preg_replace('/^ribu\//i', '10*3/', $s) ?? $s;

        return $s;
    }
}
