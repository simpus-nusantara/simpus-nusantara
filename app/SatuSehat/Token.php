<?php

namespace App\SatuSehat;

use App\Models\Integrasi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Access token OAuth2 SatuSehat, disimpan sebentar agar tidak diminta untuk setiap pencarian. */
class Token
{
    /** @throws ConnectionException */
    public static function ambil(Integrasi $integrasi): ?string
    {
        $url = UjiKoneksi::URL[$integrasi->pengaturan['environment']] ?? null;
        $rahasia = $integrasi->rahasia ?? [];

        if ($url === null) {
            return null;
        }

        $kunci = 'satusehat-token-'.$integrasi->getKey();
        $token = Cache::remember($kunci, 50 * 60, function () use ($url, $rahasia): ?string {
            $r = Http::timeout(20)->asForm()->post("{$url}/oauth2/v1/accesstoken?grant_type=client_credentials", [
                'client_id' => $rahasia['client_id'] ?? '', 'client_secret' => $rahasia['secret_key'] ?? '',
            ]);

            return $r->json('access_token');
        });

        if (! $token) {
            Cache::forget($kunci);
        }

        return $token;
    }
}
