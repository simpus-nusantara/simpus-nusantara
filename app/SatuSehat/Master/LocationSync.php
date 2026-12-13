<?php

namespace App\SatuSehat\Master;

use App\Models\Gudang;
use App\Models\Poli;
use App\Models\Puskesmas;
use App\Models\SatuSehatResource;
use App\SatuSehat\Client;

/** Sinkronisasi master ruangan (Poli dan Gudang Farmasi) ke FHIR Location SatuSehat. */
class LocationSync
{
    /** @return array{ok: bool, location_id?: string, pesan?: string} */
    public static function pastikanPoli(Client $client, Poli $poli): array
    {
        return self::pastikan($client, 'poli', (string) $poli->getKey(), (string) $poli->getAttribute('nama'), (string) $poli->getAttribute('awalan'), $poli->getAttribute('location_id'), function (string $id) use ($poli): void {
            $poli->update(['location_id' => $id]);
        });
    }

    /** @return array{ok: bool, location_id?: string, pesan?: string} */
    public static function pastikanGudang(Client $client, Gudang $gudang): array
    {
        return self::pastikan($client, 'gudang', (string) $gudang->getKey(), (string) $gudang->getAttribute('nama'), (string) $gudang->getAttribute('kode'), $gudang->getAttribute('location_id'), function (string $id) use ($gudang): void {
            $gudang->update(['location_id' => $id]);
        });
    }

    /**
     * @param  callable(string): void  $simpanId
     * @return array{ok: bool, location_id?: string, pesan?: string}
     */
    private static function pastikan(Client $client, string $sumberType, string $sumberId, string $nama, string $kode, ?string $locationId, callable $simpanId): array
    {
        if (is_string($locationId) && trim($locationId) !== '') {
            return ['ok' => true, 'location_id' => trim($locationId)];
        }

        $rekam = SatuSehatResource::query()->firstOrNew([
            'resource_type' => 'Location',
            'sumber_type' => $sumberType,
            'sumber_id' => $sumberId,
            'sub_kunci' => '',
        ]);

        if ($rekam->satusehat_id) {
            $simpanId($rekam->satusehat_id);

            return ['ok' => true, 'location_id' => $rekam->satusehat_id];
        }

        $puskesmas = Puskesmas::find($client->puskesmasId());
        $payload = self::susunPayload($client->orgId(), $nama, $kode !== '' ? $kode : $sumberId, $puskesmas);
        $respons = $client->post('Location', $payload);

        $rekam->fill([
            'status' => $respons['ok'] ? SatuSehatResource::STATUS_TERKIRIM : SatuSehatResource::STATUS_GAGAL,
            'percobaan' => $rekam->percobaan + 1,
            'kode_http' => $respons['kode'],
            'pesan_galat' => $respons['pesan'],
            'payload_hash' => hash('sha256', (string) json_encode($payload)),
            'satusehat_id' => $respons['ok'] ? $respons['id'] : $rekam->satusehat_id,
            'terkirim_at' => $respons['ok'] ? now() : $rekam->terkirim_at,
        ])->save();

        if (! $respons['ok'] || ! $respons['id']) {
            return ['ok' => false, 'pesan' => $respons['pesan'] ?? 'Gagal membuat Location di SatuSehat.'];
        }

        $simpanId($respons['id']);

        return ['ok' => true, 'location_id' => $respons['id']];
    }

    /** @return array<string, mixed> */
    public static function susunPayload(string $orgId, string $nama, string $kode, ?Puskesmas $puskesmas): array
    {
        $payload = [
            'resourceType' => 'Location',
            'identifier' => [[
                'system' => "http://sys-ids.kemkes.go.id/location/{$orgId}",
                'value' => $kode,
            ]],
            'status' => 'active',
            'name' => $nama,
            'description' => $puskesmas ? "{$nama} — {$puskesmas->nama}" : $nama,
            'mode' => 'instance',
            'physicalType' => [
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/location-physical-type',
                    'code' => 'ro',
                    'display' => 'Room',
                ]],
            ],
            'managingOrganization' => ['reference' => "Organization/{$orgId}"],
        ];

        $wilayah = (string) ($puskesmas?->wilayah_kode ?? '');
        $alamat = trim((string) ($puskesmas?->alamat ?? ''));

        if ($alamat !== '' || preg_match('/^\d{10}$/', $wilayah) === 1) {
            $address = [
                'use' => 'work',
                'line' => [$alamat !== '' ? $alamat : ($puskesmas?->nama ?? $nama)],
                'country' => 'ID',
            ];

            if (preg_match('/^\d{10}$/', $wilayah) === 1) {
                $address['extension'] = [[
                    'url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode',
                    'extension' => [
                        ['url' => 'province', 'valueCode' => substr($wilayah, 0, 2)],
                        ['url' => 'city', 'valueCode' => substr($wilayah, 0, 4)],
                        ['url' => 'district', 'valueCode' => substr($wilayah, 0, 6)],
                        ['url' => 'village', 'valueCode' => $wilayah],
                    ],
                ]];
            }

            $payload['address'] = $address;
        }

        return $payload;
    }
}
