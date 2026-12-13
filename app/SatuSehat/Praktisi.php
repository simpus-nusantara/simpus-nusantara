<?php

namespace App\SatuSehat;

use App\Models\Integrasi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Pencarian tenaga kesehatan (FHIR Practitioner) di SatuSehat untuk mengambil nomor IHS. */
class Praktisi
{
    /**
     * @param  list<string>  $nik
     * @return array{galat?: string, ihs?: array<string, string|null>} IHS per NIK; null bila tidak ditemukan atau gagal
     */
    public static function ihsDariNik(Integrasi $integrasi, array $nik): array
    {
        $url = UjiKoneksi::URL[$integrasi->pengaturan['environment']] ?? null;

        if ($url === null) {
            return ['galat' => 'Environment SatuSehat tidak dikenal.'];
        }

        try {
            $token = Token::ambil($integrasi);

            if (! $token) {
                return ['galat' => 'Gagal memperoleh token (periksa Client ID / Secret key).'];
            }

            $hasil = [];

            foreach (array_chunk($nik, 10) as $kelompok) {
                $respons = Http::pool(fn (Pool $pool) => array_map(
                    fn (string $n) => $pool->as($n)->timeout(20)->withToken($token)
                        ->get("{$url}/fhir-r4/v1/Practitioner", ['identifier' => "https://fhir.kemkes.go.id/id/nik|{$n}"]),
                    $kelompok,
                ));

                foreach ($kelompok as $n) {
                    $r = $respons[$n] ?? null;
                    $hasil[$n] = $r instanceof Response && $r->successful() ? ($r->json('entry.0.resource.id') ?: null) : null;
                }
            }
        } catch (ConnectionException) {
            return ['galat' => 'Gagal terhubung ke server SatuSehat.'];
        }

        return ['ihs' => $hasil];
    }
}
