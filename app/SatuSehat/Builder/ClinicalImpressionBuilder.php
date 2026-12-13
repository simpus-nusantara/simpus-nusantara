<?php

namespace App\SatuSehat\Builder;

use App\Models\Kunjungan;
use App\Models\Pemeriksaan;
use App\SatuSehat\Terminologi;

/** Menyusun payload FHIR ClinicalImpression dari prognosa dan kesimpulan pemeriksaan dokter. */
class ClinicalImpressionBuilder
{
    /**
     * @param  list<string>  $conditionIds
     * @param  list<string>  $investigationIds
     * @param  array{kode: string, nama: string}|null  $diagnosaUtama
     * @return array<string, mixed>
     */
    public static function buat(
        string $orgId,
        Kunjungan $kunjungan,
        Pemeriksaan $pemeriksaan,
        string $encounterId,
        string $patientIhs,
        string $assessorIhs,
        array $conditionIds,
        array $investigationIds,
        ?array $diagnosaUtama,
        string $zona,
    ): array {
        $pasienNama = (string) $kunjungan->pasien->getAttribute('nama');
        $waktuIso = Terminologi::waktuIso($pemeriksaan->getAttribute('pulang_at') ?? $pemeriksaan->getAttribute('updated_at') ?? now(), $zona);
        $prognosaTeks = (string) ($pemeriksaan->getAttribute('prognosa') ?? '');
        $prognosaSnomed = Terminologi::PROGNOSA_SNOMED[$prognosaTeks] ?? ['kode' => '170968001', 'display' => 'Prognosis good'];
        $ringkasan = trim((string) ($pemeriksaan->getAttribute('catatan_prognosa') ?: $prognosaTeks ?: $pemeriksaan->getAttribute('keluhan_utama')));

        $payload = [
            'resourceType' => 'ClinicalImpression',
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/clinicalimpression/{$orgId}",
                'use' => 'official',
                'value' => (string) $pemeriksaan->getKey(),
            ]],
            'status' => 'completed',
            'description' => (string) ($pemeriksaan->getAttribute('keluhan_utama') ?: '-'),
            'subject' => [
                'reference' => "Patient/{$patientIhs}",
                'display' => $pasienNama,
            ],
            'encounter' => [
                'reference' => "Encounter/{$encounterId}",
                'display' => "Kunjungan {$pasienNama}",
            ],
            'effectiveDateTime' => $waktuIso,
            'date' => $waktuIso,
            'assessor' => ['reference' => "Practitioner/{$assessorIhs}"],
            'problem' => array_map(
                fn (string $id): array => ['reference' => "Condition/{$id}"],
                $conditionIds,
            ),
            'summary' => $ringkasan !== '' ? $ringkasan : 'Pemeriksaan rawat jalan selesai.',
            'prognosisCodeableConcept' => [[
                'coding' => [[
                    'system' => 'http://snomed.info/sct',
                    'code' => $prognosaSnomed['kode'],
                    'display' => $prognosaSnomed['display'],
                ]],
            ]],
        ];

        if ($investigationIds !== []) {
            $payload['investigation'] = [[
                'code' => ['text' => 'Hasil Pemeriksaan Penunjang'],
                'item' => array_map(
                    fn (string $ref): array => ['reference' => $ref],
                    $investigationIds,
                ),
            ]];
        }

        if ($diagnosaUtama !== null && $conditionIds !== []) {
            $payload['finding'] = [[
                'itemCodeableConcept' => [
                    'coding' => [[
                        'system' => 'http://hl7.org/fhir/sid/icd-10',
                        'code' => $diagnosaUtama['kode'],
                        'display' => $diagnosaUtama['nama'],
                    ]],
                ],
                'itemReference' => ['reference' => "Condition/{$conditionIds[0]}"],
            ]];
        }

        return $payload;
    }
}
