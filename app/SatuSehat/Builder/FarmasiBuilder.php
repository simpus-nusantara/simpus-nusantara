<?php

namespace App\SatuSehat\Builder;

use App\Models\Kunjungan;
use App\Models\Obat;
use App\SatuSehat\Terminologi;

/** Menyusun payload FHIR MedicationRequest dan MedicationDispense. */
class FarmasiBuilder
{
    /**
     * @param  array<string, mixed>  $item
     * @param  array{kode: string, nama: string}|null  $diagnosaUtama
     * @return array<string, mixed>
     */
    public static function resep(
        string $orgId,
        Kunjungan $kunjungan,
        string $encounterId,
        string $patientIhs,
        string $requesterIhs,
        string $requesterNama,
        string $medicationId,
        Obat $obat,
        array $item,
        int $indeks,
        ?array $diagnosaUtama,
        string $authoredOn,
    ): array {
        $pasienNama = (string) $kunjungan->pasien->getAttribute('nama');
        $aturanTeks = (string) ($item['aturan'] ?? '1 x 1');
        $aturan = Terminologi::uraiAturanPakai($aturanTeks);
        $sediaan = Terminologi::sediaanObat((string) $obat->getAttribute('sediaan'));
        $noResep = (string) $kunjungan->getKey();
        $qty = max(1, (int) ($item['qty'] ?? 1));

        $payload = [
            'resourceType' => 'MedicationRequest',
            'identifier' => [
                [
                    'system' => "http://sys-ids.kemkes.go.id/prescription/{$orgId}",
                    'use' => 'official',
                    'value' => $noResep,
                ],
                [
                    'system' => "http://sys-ids.kemkes.go.id/prescription-item/{$orgId}",
                    'use' => 'official',
                    'value' => "{$noResep}-".($indeks + 1),
                ],
            ],
            'status' => 'completed',
            'intent' => 'order',
            'category' => [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/medicationrequest-category',
                    'code' => 'outpatient',
                    'display' => 'Outpatient',
                ]],
            ]],
            'priority' => 'routine',
            'medicationReference' => [
                'reference' => "Medication/{$medicationId}",
                'display' => (string) $obat->getAttribute('nama'),
            ],
            'subject' => [
                'reference' => "Patient/{$patientIhs}",
                'display' => $pasienNama,
            ],
            'encounter' => ['reference' => "Encounter/{$encounterId}"],
            'authoredOn' => $authoredOn,
            'requester' => [
                'reference' => "Practitioner/{$requesterIhs}",
                'display' => $requesterNama,
            ],
            'courseOfTherapyType' => [
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/medicationrequest-course-of-therapy',
                    'code' => 'acute',
                    'display' => 'Short course (acute) therapy',
                ]],
            ],
            'dosageInstruction' => [[
                'sequence' => 1,
                'text' => $aturanTeks,
                'timing' => [
                    'repeat' => [
                        'frequency' => $aturan['frekuensi'],
                        'period' => $aturan['periode'],
                        'periodUnit' => $aturan['unit_periode'],
                    ],
                ],
                'route' => [
                    'coding' => [[
                        'system' => 'http://www.whocc.no/atc',
                        'code' => 'O',
                        'display' => 'Oral',
                    ]],
                ],
                'doseAndRate' => [[
                    'type' => [
                        'coding' => [[
                            'system' => 'http://terminology.hl7.org/CodeSystem/dose-rate-type',
                            'code' => 'ordered',
                            'display' => 'Ordered',
                        ]],
                    ],
                    'doseQuantity' => [
                        'value' => $aturan['dosis'],
                        'unit' => $sediaan['hl7_kode'],
                        'system' => 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm',
                        'code' => $sediaan['hl7_kode'],
                    ],
                ]],
            ]],
            'dispenseRequest' => [
                'quantity' => [
                    'value' => $qty,
                    'unit' => $sediaan['hl7_kode'],
                    'system' => 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm',
                    'code' => $sediaan['hl7_kode'],
                ],
                'performer' => ['reference' => "Organization/{$orgId}"],
            ],
        ];

        if ($diagnosaUtama !== null) {
            $payload['reasonCode'] = [[
                'coding' => [[
                    'system' => 'http://hl7.org/fhir/sid/icd-10',
                    'code' => $diagnosaUtama['kode'],
                    'display' => $diagnosaUtama['nama'],
                ]],
            ]];
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public static function serah(
        string $orgId,
        Kunjungan $kunjungan,
        string $encounterId,
        string $patientIhs,
        string $performerIhs,
        string $performerNama,
        string $locationId,
        string $locationNama,
        string $medicationId,
        string $medicationRequestId,
        Obat $obat,
        array $item,
        int $indeks,
        string $waktuSiapIso,
        string $waktuSerahIso,
    ): array {
        $pasienNama = (string) $kunjungan->pasien->getAttribute('nama');
        $aturanTeks = (string) ($item['aturan'] ?? '1 x 1');
        $aturan = Terminologi::uraiAturanPakai($aturanTeks);
        $sediaan = Terminologi::sediaanObat((string) $obat->getAttribute('sediaan'));
        $noResep = (string) $kunjungan->getKey();
        $qty = max(1, (int) ($item['qty'] ?? 1));

        return [
            'resourceType' => 'MedicationDispense',
            'identifier' => [
                [
                    'system' => "http://sys-ids.kemkes.go.id/prescription/{$orgId}",
                    'use' => 'official',
                    'value' => $noResep,
                ],
                [
                    'system' => "http://sys-ids.kemkes.go.id/prescription-item/{$orgId}",
                    'use' => 'official',
                    'value' => "{$noResep}-".($indeks + 1),
                ],
            ],
            'status' => 'completed',
            'category' => [
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/fhir/CodeSystem/medicationdispense-category',
                    'code' => 'outpatient',
                    'display' => 'Outpatient',
                ]],
            ],
            'medicationReference' => [
                'reference' => "Medication/{$medicationId}",
                'display' => (string) $obat->getAttribute('nama'),
            ],
            'subject' => [
                'reference' => "Patient/{$patientIhs}",
                'display' => $pasienNama,
            ],
            'context' => ['reference' => "Encounter/{$encounterId}"],
            'performer' => [[
                'actor' => [
                    'reference' => "Practitioner/{$performerIhs}",
                    'display' => $performerNama,
                ],
            ]],
            'location' => [
                'reference' => "Location/{$locationId}",
                'display' => $locationNama,
            ],
            'authorizingPrescription' => [[
                'reference' => "MedicationRequest/{$medicationRequestId}",
            ]],
            'quantity' => [
                'system' => 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm',
                'code' => $sediaan['hl7_kode'],
                'value' => $qty,
            ],
            'whenPrepared' => $waktuSiapIso,
            'whenHandedOver' => $waktuSerahIso,
            'dosageInstruction' => [[
                'sequence' => 1,
                'text' => $aturanTeks,
                'timing' => [
                    'repeat' => [
                        'frequency' => $aturan['frekuensi'],
                        'period' => $aturan['periode'],
                        'periodUnit' => $aturan['unit_periode'],
                    ],
                ],
                'doseAndRate' => [[
                    'type' => [
                        'coding' => [[
                            'system' => 'http://terminology.hl7.org/CodeSystem/dose-rate-type',
                            'code' => 'ordered',
                            'display' => 'Ordered',
                        ]],
                    ],
                    'doseQuantity' => [
                        'value' => $aturan['dosis'],
                        'unit' => $sediaan['hl7_kode'],
                        'system' => 'http://terminology.hl7.org/CodeSystem/v3-orderableDrugForm',
                        'code' => $sediaan['hl7_kode'],
                    ],
                ]],
            ]],
        ];
    }
}
