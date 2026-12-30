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
 * Web service BPJS untuk FKTP (PCare, Antrean Online, dan i-Care) dengan kredensial puskesmas yang sedang masuk.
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
        'icare' => ['Development' => 'ihs_dev', 'Production' => 'wsihs'],
    ];

    private const WAJIB = [
        'pcare' => ['const_id', 'secret_key', 'user_key_pcare', 'username_pcare', 'password_pcare'],
        'antrol' => ['const_id', 'secret_key', 'user_key_antrol'],
        // i-Care FKTP memakai user key dan akun PCare.
        'icare' => ['const_id', 'secret_key', 'user_key_pcare', 'username_pcare', 'password_pcare'],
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

    public function lingkungan(): string
    {
        return $this->environment;
    }

    /** Kredensial layanan ($layanan: pcare atau antrol) sudah lengkap. */
    public function siap(string $layanan): bool
    {
        return ! array_filter(self::WAJIB[$layanan], fn (string $k) => ($this->rahasia[$k] ?? '') === '');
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

    /**
     * Kirim data (POST/PUT/DELETE) ke BPJS. Badan dikirim sebagai JSON bertipe text/plain, sesuai ketentuan BPJS.
     *
     * `sementara` bernilai true bila kegagalannya layak dicoba ulang (tak tersambung, kode 5xx, bukan JSON).
     * Sambungan diulang SEKALI hanya bila tidak pernah terbentuk; bila data sudah terkirim tetapi BPJS tidak
     * menjawab, tidak diulang supaya tidak muncul data ganda.
     *
     * @param  array<string, mixed>|null  $payload
     * @return array{ok: bool, kode: int, pesan: string, isi: mixed, sementara: bool}
     */
    public function kirim(string $layanan, string $metode, string $path, ?array $payload = null): array
    {
        $bpjs = $this->paket($layanan);
        $url = $this->url($bpjs, $path);
        $badan = $payload === null ? null : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // PCare dan Antrean meminta text/plain; i-Care meminta application/json.
        $jenisBadan = $layanan === 'icare' ? 'application/json' : 'text/plain';

        $kirim = function () use ($bpjs, $url, $metode, $badan, $jenisBadan): Response {
            $request = $this->siapkan(Http::createPendingRequest(), $bpjs)->connectTimeout(8);

            return ($badan === null ? $request : $request->withBody($badan, $jenisBadan))->send(strtoupper($metode), $url);
        };

        try {
            try {
                $respons = $kirim();
            } catch (ConnectionException $e) {
                if (! preg_match('/timed out after|Resolving timed out|Failed to connect|Could not resolve|Connection refused/i', $e->getMessage())) {
                    throw $e;
                }
                $respons = $kirim();
            }
        } catch (ConnectionException) {
            return ['ok' => false, 'kode' => 0, 'pesan' => 'Gagal terhubung ke server BPJS.', 'isi' => null, 'sementara' => true];
        }

        $hasil = $this->baca($respons, $bpjs);
        $hasil['pesan'] = self::rinciPesan($hasil['pesan'], $hasil['isi'], $hasil['ok']);

        return [...$hasil, 'sementara' => ! $hasil['ok'] && ($hasil['kode'] >= 500 || ! is_array($respons->json()))];
    }

    /** i-Care dibuka dengan akun dokter sendiri, bukan akun PCare faskes. */
    public function denganAkun(string $username, string $password): self
    {
        $salinan = clone $this;
        $salinan->rahasia = [...$this->rahasia, 'username_pcare' => $username, 'password_pcare' => $password];

        return $salinan;
    }

    /**
     * Tautan sekali pakai ke riwayat pelayanan peserta di i-Care JKN.
     * Hanya alamat HTTPS milik BPJS yang diterima, karena peramban akan diarahkan ke sana.
     */
    public function riwayatIcare(string $noKartu): string
    {
        $hasil = $this->kirim('icare', 'POST', 'api/pcare/validate', ['param' => $noKartu]);

        if (! $hasil['ok']) {
            throw new BpjsException("i-Care ({$hasil['kode']}): ".($hasil['pesan'] ?: 'permintaan ditolak BPJS.'));
        }

        $url = is_array($hasil['isi']) ? (string) ($hasil['isi']['url'] ?? '') : '';
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! str_ends_with((string) parse_url($url, PHP_URL_HOST), '.bpjs-kesehatan.go.id')) {
            throw new BpjsException('i-Care tidak mengembalikan tautan riwayat yang sah.');
        }

        return $url;
    }

    /** Gabungkan pesan meta dengan rincian "kolom: pesan" yang dikembalikan PCare saat validasi gagal (412). */
    private static function rinciPesan(string $pesan, mixed $isi, bool $ok): string
    {
        if ($ok || ! is_array($isi)) {
            return $pesan;
        }

        $rinci = collect($isi)->filter(fn ($b) => is_array($b))
            ->map(fn (array $b) => trim(($b['field'] ?? '').': '.($b['message'] ?? ''), ': '))->filter()->implode('; ');

        return $rinci === '' ? $pesan : trim("{$pesan} {$rinci}");
    }

    private function paket(string $layanan): PcareService
    {
        $kurang = array_filter(self::WAJIB[$layanan], fn (string $k) => ($this->rahasia[$k] ?? '') === '');

        if ($kurang) {
            throw new BpjsException('Kredensial BPJS belum lengkap: '.implode(', ', array_map(fn (string $k) => Integrasi::SPEC['bpjs']['rahasia'][$k][0], $kurang)).'.');
        }

        $r = $this->rahasia;
        $akunPcare = $layanan !== 'antrol';

        return new PcareService([
            'cons_id' => $r['const_id'],
            'secret_key' => $r['secret_key'],
            'user_key' => $r[$akunPcare ? 'user_key_pcare' : 'user_key_antrol'],
            'base_url' => self::BASE_URL[$this->environment],
            'service_name' => self::SERVICE[$layanan][$this->environment],
            // Antrean FKTP tidak memakai X-Authorization.
            ...($akunPcare ? ['username' => $r['username_pcare'], 'password' => $r['password_pcare'], 'app_code' => '095'] : []),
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
