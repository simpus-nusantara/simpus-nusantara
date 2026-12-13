<?php

namespace App\SatuSehat\Builder;

use App\Models\Kunjungan;
use App\Models\Pemeriksaan;
use App\SatuSehat\Terminologi;

/** Menyusun payload FHIR Encounter untuk SatuSehat. */
class EncounterBuilder
{
    /** @return array<string, mixed> */
    public static function buat(
        string $orgId,
        Kunjungan $kunjungan,
        string $patientIhs,
        string $practitionerIhs,
        string $practitionerNama,
        string $locationId,
        string $zona,
    ): array {
        $pasienNama = (string) $kunjungan->pasien->getAttribute('nama');
        $poliNama = (string) $kunjungan->poli->getAttribute('nama');
        $mulai = Terminologi::waktuIso($kunjungan->getAttribute('dipanggil_at') ?? $kunjungan->getAttribute('created_at') ?? now(), $zona);
        $status = $kunjungan->tahap->value === 'diperiksa' ? 'in-progress' : 'arrived';

        $history = [['status' => 'arrived', 'period' => ['start' => $mulai]]];
        if ($status === 'in-progress') {
            $history[0]['period']['end'] = $mulai;
            $history[] = ['status' => 'in-progress', 'period' => ['start' => $mulai]];
        }

        return [
            'resourceType' => 'Encounter',
            'status' => $status,
            'class' => [
                'system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode',
                'code' => 'AMB',
                'display' => 'ambulatory',
            ],
            'subject' => [
                'reference' => "Patient/{$patientIhs}",
                'display' => $pasienNama,
            ],
            'participant' => [[
                'type' => [[
                    'coding' => [[
                        'system' => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType',
                        'code' => 'ATND',
                        'display' => 'attender',
                    ]],
                ]],
                'individual' => [
                    'reference' => "Practitioner/{$practitionerIhs}",
                    'display' => $practitionerNama,
                ],
            ]],
            'period' => ['start' => $mulai],
            'location' => [[
                'location' => [
                    'reference' => "Location/{$locationId}",
                    'display' => $poliNama,
                ],
            ]],
            'statusHistory' => $history,
            'serviceProvider' => ['reference' => "Organization/{$orgId}"],
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/encounter/{$orgId}",
                'value' => (string) $kunjungan->getKey(),
            ]],
        ];
    }

    /**
     * @param  list<array{id: string, display: string}>  $kondisi
     * @return array<string, mixed>
     */
    public static function selesai(
        string $orgId,
        string $encounterId,
        Kunjungan $kunjungan,
        ?Pemeriksaan $pemeriksaan,
        array $kondisi,
        string $patientIhs,
        string $practitionerIhs,
        string $practitionerNama,
        string $locationId,
        string $zona,
    ): array {
        $pasienNama = (string) $kunjungan->pasien->getAttribute('nama');
        $poliNama = (string) $kunjungan->poli->getAttribute('nama');

        $datang = Terminologi::waktuIso($kunjungan->getAttribute('created_at') ?? now(), $zona);
        $mulai = Terminologi::waktuIso($pemeriksaan?->getAttribute('masuk_at') ?? $kunjungan->getAttribute('dipanggil_at') ?? $kunjungan->getAttribute('created_at') ?? now(), $zona);
        $selesai = Terminologi::waktuIso($pemeriksaan?->getAttribute('pulang_at') ?? $pemeriksaan?->getAttribute('obat_diserahkan_at') ?? $pemeriksaan?->getAttribute('updated_at') ?? now(), $zona); // tetap sama tiap kirim agar pengiriman ulang idempoten

        $diagnosis = [];
        foreach ($kondisi as $i => $item) {
            $diagnosis[] = [
                'condition' => [
                    'reference' => "Condition/{$item['id']}",
                    'display' => $item['display'],
                ],
                'use' => [
                    'coding' => [[
                        'system' => 'http://terminology.hl7.org/CodeSystem/diagnosis-role',
                        'code' => 'DD',
                        'display' => 'Discharge diagnosis',
                    ]],
                ],
                'rank' => $i + 1,
            ];
        }

        $payload = [
            'resourceType' => 'Encounter',
            'id' => $encounterId,
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/encounter/{$orgId}",
                'value' => (string) $kunjungan->getKey(),
            ]],
            'status' => 'finished',
            'class' => [
                'system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode',
                'code' => 'AMB',
                'display' => 'ambulatory',
            ],
            'subject' => [
                'reference' => "Patient/{$patientIhs}",
                'display' => $pasienNama,
            ],
            'participant' => [[
                'type' => [[
                    'coding' => [[
                        'system' => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType',
                        'code' => 'ATND',
                        'display' => 'attender',
                    ]],
                ]],
                'individual' => [
                    'reference' => "Practitioner/{$practitionerIhs}",
                    'display' => $practitionerNama,
                ],
            ]],
            'period' => ['start' => $datang, 'end' => $selesai],
            'location' => [[
                'location' => [
                    'reference' => "Location/{$locationId}",
                    'display' => $poliNama,
                ],
            ]],
            'statusHistory' => [
                ['status' => 'arrived', 'period' => ['start' => $datang, 'end' => $mulai]],
                ['status' => 'in-progress', 'period' => ['start' => $mulai, 'end' => $selesai]],
                ['status' => 'finished', 'period' => ['start' => $selesai, 'end' => $selesai]],
            ],
            'serviceProvider' => ['reference' => "Organization/{$orgId}"],
        ];

        if ($diagnosis !== []) {
            $payload['diagnosis'] = $diagnosis;
        }

        $pulang = (string) ($pemeriksaan?->getAttribute('status_pulang') ?? '');
        if ($pulang !== '' && isset(Terminologi::STATUS_PULANG[$pulang])) {
            $disp = Terminologi::STATUS_PULANG[$pulang];
            $payload['hospitalization'] = [
                'dischargeDisposition' => [
                    'coding' => [[
                        'system' => 'http://terminology.hl7.org/CodeSystem/discharge-disposition',
                        'code' => $disp['kode'],
                        'display' => $disp['display'],
                    ]],
                    'text' => $pulang,
                ],
            ];
        }

        return $payload;
    }
}
