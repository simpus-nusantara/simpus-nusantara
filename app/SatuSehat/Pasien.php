<?php

namespace App\SatuSehat;

use App\Models\Integrasi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Pencarian pasien (FHIR Patient) di SatuSehat. */
class Pasien
{
    /**
     * @param  array<string, mixed>  $kriteria  nik, nama, tgl_lahir (Y-m-d), jk (L|P)
     * @return array{galat?: string, pasien?: list<array<string, string>>}
     */
    public static function cari(Integrasi $integrasi, array $kriteria): array
    {
        $url = UjiKoneksi::URL[$integrasi->pengaturan['environment']] ?? null;
        $nik = (string) ($kriteria['nik'] ?? '');
        $nama = trim((string) ($kriteria['nama'] ?? ''));
        $lahir = (string) ($kriteria['tgl_lahir'] ?? '');
        $jk = (string) ($kriteria['jk'] ?? '');

        if ($url === null) {
            return ['galat' => 'Environment SatuSehat tidak dikenal.'];
        }

        if ($nik === '' && (mb_strlen($nama) < 3 || $lahir === '' || $jk === '')) {
            return ['pasien' => []];
        }

        try {
            $token = Token::ambil($integrasi);

            if (! $token) {
                return ['galat' => 'Gagal memperoleh token (periksa Client ID / Secret key).'];
            }

            $kunciNik = "https://fhir.kemkes.go.id/id/nik|{$nik}";
            $lengkap = mb_strlen($nama) >= 3 && $lahir !== '' && $jk !== '';
            $gabungan = ['name' => $nama, 'birthdate' => $lahir, 'gender' => $jk === 'L' ? 'male' : 'female'];
            // Pencarian NIK saja hanya mengembalikan identitas dasar (tanpa alamat). Bila nama, tanggal lahir & jenis kelamin
            // juga ada, kirim semuanya agar SatuSehat menyertakan alamat; bila kosong (mis. nama berbeda), jatuh ke NIK saja.
            $kueri = match (true) {
                $nik !== '' && $lengkap => [$gabungan + ['identifier' => $kunciNik], ['identifier' => $kunciNik]],
                $nik !== '' => [['identifier' => $kunciNik]],
                default => [$gabungan],
            };
            $r = null;

            foreach ($kueri as $query) {
                $r = self::minta($url, $token, $query);

                // Token di cache bisa sudah dicabut SatuSehat: buang lalu coba sekali lagi dengan token baru.
                if ($r->status() === 401) {
                    Cache::forget(Token::kunci($integrasi));
                    $token = (string) Token::ambil($integrasi);
                    $r = self::minta($url, $token, $query);
                }

                if (! $r->successful() || ($r->json('entry') ?? []) !== []) {
                    break;
                }
            }
        } catch (ConnectionException) {
            return ['galat' => 'Gagal terhubung ke server SatuSehat.'];
        }

        if (! $r->successful()) {
            return ['galat' => (string) ($r->json('issue.0.diagnostics') ?? "HTTP {$r->status()}")];
        }

        return ['pasien' => array_map(self::ringkas(...), array_column($r->json('entry') ?? [], 'resource'))];
    }

    /** @param  array<string, string>  $query */
    private static function minta(string $url, string $token, array $query): Response
    {
        return Http::timeout(20)->withToken($token)->get("{$url}/fhir-r4/v1/Patient", $query);
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array<string, string>
     */
    private static function ringkas(array $p): array
    {
        $temu = static function (mixed $daftar, string $kunci, string $nilai): array {
            foreach (is_array($daftar) ? $daftar : [] as $e) {
                if (is_array($e) && str_contains((string) ($e[$kunci] ?? ''), $nilai)) {
                    return $e;
                }
            }

            return [];
        };
        $ident = fn (string $sistem): string => (string) ($temu($p['identifier'] ?? [], 'system', $sistem)['value'] ?? '');
        $telepon = (string) ($temu($p['telecom'] ?? [], 'system', 'phone')['value'] ?? '');
        $alamat = $p['address'][0] ?? [];
        $kode = $temu($alamat['extension'] ?? [], 'url', 'administrativeCode')['extension'] ?? [];
        $ambil = fn (string $u): string => (string) ($temu($kode, 'url', $u)['valueCode'] ?? '');
        $nol = fn (string $n): string => ctype_digit($n) ? str_pad($n, 3, '0', STR_PAD_LEFT) : '';

        return [
            'ihs' => (string) ($p['id'] ?? ''),
            'nik' => $ident('/nik'),
            'nama' => (string) ($p['name'][0]['text'] ?? ''),
            'telepon' => $telepon,
            'alamat' => trim((string) ($alamat['line'][0] ?? '')),
            'desa' => $ambil('village'),
            'rt' => $nol($ambil('rt')),
            'rw' => $nol($ambil('rw')),
        ];
    }
}
