<?php

namespace App\SatuSehat;

use App\Models\Integrasi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Klien HTTP FHIR R4 SatuSehat per puskesmas dengan manajemen token OAuth2 dan retry ringan. */
class Client
{
    private function __construct(
        private Integrasi $integrasi,
        private string $baseUrl,
        private string $orgId,
    ) {}

    public static function buat(?Integrasi $integrasi = null, bool $harusAktif = true): ?self
    {
        $integrasi ??= Integrasi::untuk('satusehat');

        if (! $integrasi->exists) {
            return null;
        }

        if ($harusAktif && ($integrasi->pengaturan['status'] ?? '') !== 'Aktif') {
            return null;
        }

        $env = (string) ($integrasi->pengaturan['environment'] ?? 'Development');
        $baseUrl = UjiKoneksi::URL[$env] ?? null;
        $orgId = trim((string) ($integrasi->pengaturan['organization_id'] ?? ''));

        if ($baseUrl === null || $orgId === '') {
            return null;
        }

        return new self($integrasi, $baseUrl, $orgId);
    }

    public function integrasi(): Integrasi
    {
        return $this->integrasi;
    }

    public function puskesmasId(): string
    {
        return (string) $this->integrasi->getAttribute('puskesmas_id');
    }

    public function orgId(): string
    {
        return $this->orgId;
    }

    /**
     * @param  array<string, scalar>  $query
     * @return array{ok: bool, kode: int, id: ?string, isi: array<string, mixed>, pesan: ?string}
     */
    public function get(string $resource, array $query = []): array
    {
        return $this->kirim('GET', $resource, $query);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, kode: int, id: ?string, isi: array<string, mixed>, pesan: ?string}
     */
    public function post(string $resource, array $payload): array
    {
        return $this->kirim('POST', $resource, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, kode: int, id: ?string, isi: array<string, mixed>, pesan: ?string}
     */
    public function put(string $resource, string $id, array $payload): array
    {
        return $this->kirim('PUT', "{$resource}/".rawurlencode($id), $payload);
    }

    /**
     * @param  list<array<string, mixed>>  $operations
     * @return array{ok: bool, kode: int, id: ?string, isi: array<string, mixed>, pesan: ?string}
     */
    public function patch(string $resource, string $id, array $operations): array
    {
        return $this->kirim('PATCH', "{$resource}/".rawurlencode($id), $operations, 'application/json-patch+json');
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array{ok: bool, kode: int, id: ?string, isi: array<string, mixed>, pesan: ?string}
     */
    private function kirim(string $metode, string $jalur, array $data = [], string $contentType = 'application/json'): array
    {
        $url = "{$this->baseUrl}/fhir-r4/v1/".ltrim($jalur, '/');

        try {
            $token = Token::ambil($this->integrasi);

            if (! $token) {
                return ['ok' => false, 'kode' => 0, 'id' => null, 'isi' => [], 'pesan' => 'Gagal memperoleh token OAuth2 SatuSehat.'];
            }

            $respons = $this->eksekusi($metode, $url, $token, $data, $contentType);

            // Token kadaluwarsa di sisi server sebelum TTL lokal habis: segarkan sekali.
            if ($respons->status() === 401) {
                Cache::forget('satusehat-token-'.$this->integrasi->getKey());
                $tokenBaru = Token::ambil($this->integrasi);

                if ($tokenBaru) {
                    $respons = $this->eksekusi($metode, $url, $tokenBaru, $data, $contentType);
                }
            }
        } catch (ConnectionException) {
            return ['ok' => false, 'kode' => 0, 'id' => null, 'isi' => [], 'pesan' => 'Gagal terhubung ke server SatuSehat.'];
        }

        $isi = $respons->json();
        $arrayIsi = is_array($isi) ? $isi : [];
        $id = isset($arrayIsi['id']) && is_scalar($arrayIsi['id']) ? (string) $arrayIsi['id'] : null;

        if ($respons->successful()) {
            return ['ok' => true, 'kode' => $respons->status(), 'id' => $id, 'isi' => $arrayIsi, 'pesan' => null];
        }

        return [
            'ok' => false,
            'kode' => $respons->status(),
            'id' => $id,
            'isi' => $arrayIsi,
            'pesan' => self::ambilPesanGalat($respons, $arrayIsi),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function eksekusi(string $metode, string $url, string $token, array $data, string $contentType): Response
    {
        /** @var PendingRequest $req */
        $req = Http::timeout(25)
            ->retry(2, 300, fn (\Throwable $e): bool => $e instanceof ConnectionException, throw: false)
            ->withToken($token)
            ->acceptJson();

        if ($metode === 'GET') {
            return $req->get($url, $data);
        }

        if ($contentType !== 'application/json') {
            $json = json_encode($data);

            return $req->withBody($json === false ? '[]' : $json, $contentType)->send($metode, $url);
        }

        return match ($metode) {
            'POST' => $req->post($url, $data),
            'PUT' => $req->put($url, $data),
            default => $req->send($metode, $url, ['json' => $data]),
        };
    }

    /**
     * @param  array<string, mixed>  $isi
     */
    private static function ambilPesanGalat(Response $respons, array $isi): string
    {
        $issue = is_array($isi['issue'][0] ?? null) ? $isi['issue'][0] : [];
        $details = is_array($issue['details'] ?? null) ? $issue['details'] : [];

        $teks = $issue['diagnostics']
            ?? $details['text']
            ?? $isi['error_description']
            ?? $isi['message']
            ?? null;

        return is_scalar($teks) && (string) $teks !== ''
            ? (string) $teks
            : "HTTP {$respons->status()}";
    }
}
