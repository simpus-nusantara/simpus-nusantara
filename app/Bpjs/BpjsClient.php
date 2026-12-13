<?php

namespace App\Bpjs;

use App\Models\Integrasi;
use Bridging\Bpjs\PCare\PcareService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Web service BPJS untuk FKTP (PCare dan Antrean Online) dengan kredensial puskesmas yang sedang masuk.
 *
 * Signature, header, otorisasi, dan dekripsi memakai paket indravscode/bridging-bpjs. Pengirimannya
 * sengaja lewat HTTP Laravel: klien bawaan paket mematikan verifikasi sertifikat TLS.
 */
class BpjsClient
{
    private const BASE_URL = ['Development' => 'https://apijkn-dev.bpjs-kesehatan.go.id', 'Production' => 'https://apijkn.bpjs-kesehatan.go.id'];

    private const SERVICE = [
        'pcare' => ['Development' => 'pcare-rest-dev', 'Production' => 'pcare-rest'],
        'antrol' => ['Development' => 'antreanfktp_dev', 'Production' => 'antreanfktp'],
    ];

    private const WAJIB = [
        'pcare' => ['const_id', 'secret_key', 'user_key_pcare', 'username_pcare', 'password_pcare'],
        'antrol' => ['const_id', 'secret_key', 'user_key_antrol'],
    ];

    /** @param array<string, string> $rahasia */
    private function __construct(private string $environment, private array $rahasia) {}

    public static function buat(bool $harusAktif = true): self
    {
        $integrasi = Integrasi::untuk('bpjs');

        if (! $integrasi->exists) {
            throw new BpjsException('Pengaturan Bridging BPJS belum diisi. Lengkapi di Konfigurasi → Pengaturan → BPJS.');
        }

        if ($harusAktif && ($integrasi->pengaturan['status'] ?? '') !== 'Aktif') {
            throw new BpjsException('Status Bridging BPJS masih Nonaktif. Aktifkan di Konfigurasi → Pengaturan → BPJS.');
        }

        return new self($integrasi->pengaturan['environment'] ?? 'Development', $integrasi->rahasia ?? []);
    }

    /** @return list<array<string, mixed>> isi daftar pada `response` */
    public function daftar(string $layanan, string $path): array
    {
        $hasil = $this->panggil($layanan, $path);

        if (! $hasil['ok']) {
            throw new BpjsException("BPJS ({$hasil['kode']}): {$hasil['pesan']}");
        }

        return self::isiDaftar($hasil['isi']);
    }

    /** @return array{ok: bool, kode: int, pesan: string, isi: mixed} */
    public function panggil(string $layanan, string $path): array
    {
        $bpjs = $this->paket($layanan);

        try {
            $respons = $this->siapkan(Http::createPendingRequest(), $bpjs)->get($this->url($bpjs, $path));
        } catch (ConnectionException) {
            throw new BpjsException('Gagal terhubung ke server BPJS.');
        }

        return $this->baca($respons, $bpjs);
    }

    /**
     * Banyak permintaan sekaligus (jadwal HFIS = 7 hari × jumlah poli). Yang gagal bernilai null.
     *
     * @param  array<string, string>  $path
     * @return array<string, list<array<string, mixed>>|null>
     */
    public function banyak(string $layanan, array $path): array
    {
        $bpjs = $this->paket($layanan);
        $respons = Http::pool(fn (Pool $pool) => array_map(
            fn (string $kunci) => $this->siapkan($pool->as($kunci), $bpjs)->get($this->url($bpjs, $path[$kunci])),
            array_keys($path),
        ), 7);

        $hasil = [];
        foreach (array_keys($path) as $kunci) {
            $r = $respons[$kunci] ?? null;
            $isi = $r instanceof Response ? $this->baca($r, $bpjs) : null;
            $hasil[$kunci] = $isi === null ? null : ($isi['ok'] ? self::isiDaftar($isi['isi']) : []);
        }

        if ($path && ! array_filter($hasil, is_array(...))) {
            throw new BpjsException('Gagal terhubung ke server BPJS.');
        }

        return $hasil;
    }

    private function paket(string $layanan): PcareService
    {
        $kurang = array_filter(self::WAJIB[$layanan], fn (string $k) => ($this->rahasia[$k] ?? '') === '');

        if ($kurang) {
            throw new BpjsException('Kredensial BPJS belum lengkap: '.implode(', ', array_map(fn (string $k) => Integrasi::SPEC['bpjs']['rahasia'][$k][0], $kurang)).'.');
        }

        $r = $this->rahasia;

        return new PcareService([
            'cons_id' => $r['const_id'],
            'secret_key' => $r['secret_key'],
            'user_key' => $r["user_key_{$layanan}"],
            'base_url' => self::BASE_URL[$this->environment],
            'service_name' => self::SERVICE[$layanan][$this->environment],
            // Antrean FKTP tidak memakai X-Authorization.
            ...($layanan === 'pcare' ? ['username' => $r['username_pcare'], 'password' => $r['password_pcare'], 'app_code' => '095'] : []),
        ]);
    }

    private function url(PcareService $bpjs, string $path): string
    {
        return "{$bpjs->getBaseUrl()}/{$bpjs->getServiceName()}/{$path}";
    }

    private function siapkan(PendingRequest $request, PcareService $bpjs): PendingRequest
    {
        return $request->timeout(20)->withHeaders($bpjs->getHeaders());
    }

    /** @return array{ok: bool, kode: int, pesan: string, isi: mixed} */
    private function baca(Response $respons, PcareService $bpjs): array
    {
        // Diperiksa dulu: paket menganggap badan non-JSON sebagai kode 201 (sukses).
        if (! is_array($respons->json())) {
            return ['ok' => false, 'kode' => $respons->status(), 'pesan' => 'Respons BPJS bukan JSON.', 'isi' => null];
        }

        try {
            $json = $bpjs->responseDecoded($respons->body());
        } catch (Throwable) {
            // Isi `response` bukan ciphertext (mis. pesan teks saat galat).
            $json = $respons->json();
        }

        $meta = $json['metaData'] ?? $json['metadata'] ?? [];
        $kode = (int) ($meta['code'] ?? $respons->status());

        return ['ok' => in_array($kode, [1, 200, 201], true), 'kode' => $kode, 'pesan' => (string) ($meta['message'] ?? ''), 'isi' => $json['response'] ?? null];
    }

    /** @return list<array<string, mixed>> */
    private static function isiDaftar(mixed $isi): array
    {
        $daftar = is_array($isi) ? ($isi['list'] ?? $isi) : [];

        return array_values(array_filter(is_array($daftar) ? $daftar : [], is_array(...)));
    }
}
