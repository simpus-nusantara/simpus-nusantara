<?php

namespace App\SatuSehat\Builder;

use App\Models\Kunjungan;
use App\SatuSehat\Terminologi;

/** Menyusun payload FHIR ServiceRequest, Specimen, dan DiagnosticReport untuk Laboratorium. */
class LabBuilder
{
    /**
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    public static function permintaan(
        string $orgId,
        Kunjungan $kunjungan,
        string $encounterId,
        string $patientIhs,
        string $requesterIhs,
        string $requesterNama,
        ?string $performerIhs,
        ?string $performerNama,
        array $order,
        string $loincKode,
        ?string $alasanText,
        string $waktuIso,
        int $indeks,
    ): array {
        $nama = (string) ($order['nama'] ?? 'Pemeriksaan Laboratorium');
        $payload = [
            'resourceType' => 'ServiceRequest',
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/servicerequest/{$orgId}",
                'value' => "{$kunjungan->getKey()}-{$indeks}",
            ]],
            'status' => 'active',
            'intent' => 'original-order',
            'priority' => 'routine',
            'category' => [[
                'coding' => [[
                    'system' => 'http://snomed.info/sct',
                    'code' => '108252007',
                    'display' => 'Laboratory procedure',
                ]],
            ]],
            'code' => [
                'coding' => [[
                    'system' => 'http://loinc.org',
                    'code' => $loincKode,
                    'display' => $nama,
                ]],
                'text' => $nama,
            ],
            'subject' => ['reference' => "Patient/{$patientIhs}"],
            'encounter' => ['reference' => "Encounter/{$encounterId}"],
            'occurrenceDateTime' => $waktuIso,
            'authoredOn' => $waktuIso,
            'requester' => [
                'reference' => "Practitioner/{$requesterIhs}",
                'display' => $requesterNama,
            ],
        ];

        if ($performerIhs !== null && $performerIhs !== '') {
            $payload['performer'] = [[
                'reference' => "Practitioner/{$performerIhs}",
                'display' => $performerNama ?: $performerIhs,
            ]];
        }

        if ($alasanText !== null && $alasanText !== '') {
            $payload['reasonCode'] = [['text' => $alasanText]];
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    public static function spesimen(
        string $orgId,
        Kunjungan $kunjungan,
        string $patientIhs,
        string $serviceRequestId,
        ?string $spesimenTeks,
        string $waktuKumpulIso,
        string $waktuTerimaIso,
        int $indeks,
    ): array {
        $snomed = Terminologi::spesimen($spesimenTeks);
        $pasienNama = (string) $kunjungan->pasien->getAttribute('nama');

        return [
            'resourceType' => 'Specimen',
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/specimen/{$orgId}",
                'value' => "{$kunjungan->getKey()}-{$indeks}",
                'assigner' => ['reference' => "Organization/{$orgId}"],
            ]],
            'status' => 'available',
            'type' => [
                'coding' => [[
                    'system' => 'http://snomed.info/sct',
                    'code' => $snomed['kode'],
                    'display' => $snomed['display'],
                ]],
            ],
            'collection' => [
                'collectedDateTime' => $waktuKumpulIso,
                'extension' => [[
                    'url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/CollectorOrganization',
                    'valueReference' => ['reference' => "Organization/{$orgId}"],
                ]],
            ],
            'subject' => [
                'reference' => "Patient/{$patientIhs}",
                'display' => $pasienNama,
            ],
            'request' => [[
                'reference' => "ServiceRequest/{$serviceRequestId}",
            ]],
            'receivedTime' => $waktuTerimaIso,
        ];
    }

    /**
     * @param  list<string>  $observationIds
     * @return array<string, mixed>
     */
    public static function laporan(
        string $orgId,
        Kunjungan $kunjungan,
        string $encounterId,
        string $patientIhs,
        string $performerIhs,
        string $loincKode,
        string $namaPanel,
        string $specimenId,
        array $observationIds,
        string $waktuIso,
        int $indeks,
        ?string $serviceRequestId = null,
    ): array {
        return [
            'resourceType' => 'DiagnosticReport',
            'basedOn' => $serviceRequestId ? [['reference' => "ServiceRequest/{$serviceRequestId}"]] : [],
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/diagnostic/{$orgId}/lab",
                'use' => 'official',
                'value' => "{$kunjungan->getKey()}-{$indeks}",
            ]],
            'status' => 'final',
            'category' => [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/v2-0074',
                    'code' => 'LAB',
                    'display' => 'Laboratory',
                ]],
            ]],
            'code' => [
                'coding' => [[
                    'system' => 'http://loinc.org',
                    'code' => $loincKode,
                    'display' => $namaPanel,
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
            'specimen' => [['reference' => "Specimen/{$specimenId}"]],
            'result' => array_map(
                fn (string $id): array => ['reference' => "Observation/{$id}"],
                $observationIds,
            ),
        ];
    }
}
