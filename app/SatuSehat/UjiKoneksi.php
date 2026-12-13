<?php

namespace App\SatuSehat;

use App\Models\Integrasi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Uji kredensial SatuSehat: ambil token OAuth2, lalu baca Organization milik puskesmas. */
class UjiKoneksi
{
    public const URL = [
        'Development' => 'https://api-satusehat-dev.dto.kemkes.go.id',
        'Staging' => 'https://api-satusehat-stg.dto.kemkes.go.id',
        'Production' => 'https://api-satusehat.kemkes.go.id',
    ];

    /** @return list<array{nama: string, ok: bool, kode: int, pesan: string, ms: int}> */
    public static function jalankan(Integrasi $integrasi): array
    {
        $rahasia = $integrasi->rahasia ?? [];
        $url = self::URL[$integrasi->pengaturan['environment']];
        $organisasi = $integrasi->pengaturan['organization_id'] ?? '';
        $token = null;

        $oauth = self::langkah('OAuth2 Token', function () use ($url, $rahasia, &$token): array {
            $r = Http::timeout(20)->asForm()->post("{$url}/oauth2/v1/accesstoken?grant_type=client_credentials", [
                'client_id' => $rahasia['client_id'] ?? '',
                'client_secret' => $rahasia['secret_key'] ?? '',
            ]);
            $token = $r->json('access_token');

            return $token
                ? [true, $r->status(), 'Token OAuth2 berhasil diperoleh']
                : [false, $r->status(), (string) ($r->json('issue.0.details.text') ?? $r->json('error_description') ?? 'Gagal memperoleh access_token (periksa Client ID / Secret key)')];
        });

        $fhir = self::langkah('FHIR Organization', function () use ($url, $organisasi, &$token): array {
            if (! $token) {
                return [false, 0, 'Dilewati karena token OAuth2 gagal diperoleh.'];
            }

            if ($organisasi === '') {
                return [false, 0, 'Organization ID belum diisi.'];
            }

            $r = Http::timeout(20)->withToken($token)->get("{$url}/fhir-r4/v1/Organization/".rawurlencode($organisasi));

            return $r->successful()
                ? [true, $r->status(), 'Organization ditemukan: '.($r->json('name') ?? $organisasi)]
                : [false, $r->status(), (string) ($r->json('issue.0.diagnostics') ?? 'Organization tidak ditemukan atau akses ditolak')];
        });

        return [$oauth, $fhir];
    }

    /**
     * @param  callable(): array{0: bool, 1: int, 2: string}  $panggil
     * @return array{nama: string, ok: bool, kode: int, pesan: string, ms: int}
     */
    private static function langkah(string $nama, callable $panggil): array
    {
        $mulai = microtime(true);

        try {
            [$ok, $kode, $pesan] = $panggil();
        } catch (ConnectionException) {
            [$ok, $kode, $pesan] = [false, 0, 'Gagal terhubung ke server SatuSehat.'];
        }

        return ['nama' => $nama, 'ok' => $ok, 'kode' => $kode, 'pesan' => $pesan, 'ms' => (int) ((microtime(true) - $mulai) * 1000)];
    }
}
