<?php

namespace App\SatuSehat\Master;

use App\Models\Obat;
use App\Models\SatuSehatResource;
use App\SatuSehat\Client;
use App\SatuSehat\Terminologi;

/** Sinkronisasi master obat ke FHIR Medication SatuSehat menggunakan kode KFA. */
class MedicationSync
{
    /** @return array{ok: bool, satusehat_id?: string, pesan?: string} */
    public static function pastikan(Client $client, Obat $obat, ?string $kunjunganId = null): array
    {
        $rekam = SatuSehatResource::query()->firstOrNew([
            'resource_type' => 'Medication',
            'sumber_type' => 'obat',
            'sumber_id' => (string) $obat->getKey(),
            'sub_kunci' => '',
        ]);

        if ($rekam->status === SatuSehatResource::STATUS_TERKIRIM && $rekam->satusehat_id) {
            return ['ok' => true, 'satusehat_id' => $rekam->satusehat_id];
        }

        $kfa = trim((string) ($obat->getAttribute('kfa') ?? ''));

        if ($kfa === '') {
            $pesan = "Obat {$obat->getAttribute('nama')} belum memiliki kode KFA.";
            $rekam->fill([
                'kunjungan_id' => $rekam->kunjungan_id ?? $kunjunganId,
                'status' => SatuSehatResource::STATUS_GAGAL,
                'pesan_galat' => $pesan,
            ])->save();

            return ['ok' => false, 'pesan' => $pesan];
        }

        $payload = self::susunPayload($client->orgId(), $obat, $kfa);
        $respons = $client->post('Medication', $payload);

        $rekam->fill([
            'kunjungan_id' => $rekam->kunjungan_id ?? $kunjunganId,
            'status' => $respons['ok'] ? SatuSehatResource::STATUS_TERKIRIM : SatuSehatResource::STATUS_GAGAL,
            'percobaan' => $rekam->percobaan + 1,
            'kode_http' => $respons['kode'],
            'pesan_galat' => $respons['pesan'],
            'payload_hash' => hash('sha256', (string) json_encode($payload)),
            'satusehat_id' => $respons['ok'] ? $respons['id'] : $rekam->satusehat_id,
            'terkirim_at' => $respons['ok'] ? now() : $rekam->terkirim_at,
        ])->save();

        if (! $respons['ok'] || ! $respons['id']) {
            return ['ok' => false, 'pesan' => $respons['pesan'] ?? 'Gagal mengirim Medication ke SatuSehat.'];
        }

        return ['ok' => true, 'satusehat_id' => $respons['id']];
    }

    /** @return array<string, mixed> */
    public static function susunPayload(string $orgId, Obat $obat, string $kfa): array
    {
        $sediaan = Terminologi::sediaanObat((string) $obat->getAttribute('sediaan'));
        $nama = (string) $obat->getAttribute('nama');
        $kode = (string) $obat->getAttribute('kode');

        return [
            'resourceType' => 'Medication',
            'meta' => [
                'profile' => ['https://fhir.kemkes.go.id/r4/StructureDefinition/Medication'],
            ],
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/medication/{$orgId}",
                'use' => 'official',
                'value' => $kode !== '' ? $kode : (string) $obat->getKey(),
            ]],
            'code' => [
                'coding' => [[
                    'system' => 'http://sys-ids.kemkes.go.id/kfa',
                    'code' => $kfa,
                    'display' => $nama,
                ]],
            ],
            'status' => 'active',
            'form' => [
                'coding' => [[
                    'system' => 'http://terminology.kemkes.go.id/CodeSystem/medication-form',
                    'code' => $sediaan['kemkes_kode'],
                    'display' => $sediaan['kemkes_nama'],
                ]],
            ],
            'extension' => [[
                'url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/MedicationType',
                'valueCodeableConcept' => [
                    'coding' => [[
                        'system' => 'http://terminology.kemkes.go.id/CodeSystem/medication-type',
                        'code' => 'NC',
                        'display' => 'Non-compound',
                    ]],
                ],
            ]],
        ];
    }
}
