<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Bpjs\BpjsClient;
use App\Bpjs\BpjsException;
use App\Http\Controllers\Controller;
use App\Models\Integrasi;
use App\Models\Wilayah;
use App\SatuSehat\Pasien as SatuSehatPasien;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pemeriksaan data pasien ke sumber luar (BPJS, SatuSehat) untuk mengisi form otomatis. */
class PasienCekController extends Controller
{
    /** Data peserta BPJS (PCare) berdasarkan NIK atau No. Kartu. */
    public function bpjs(Request $request): JsonResponse
    {
        $request->validate(['oleh' => ['required', 'in:nik,noka'], 'nilai' => ['required', 'regex:/^\d{13,16}$/']]);
        $oleh = $request->string('oleh')->toString();
        $nilai = $request->string('nilai')->toString();

        try {
            $hasil = BpjsClient::buat()->panggil('pcare', 'peserta/'.($oleh === 'nik' ? 'nik/' : '').$nilai);
        } catch (BpjsException $e) {
            return response()->json(['pesan' => $e->getMessage()], 422);
        }

        $x = $hasil['isi'];

        if (! $hasil['ok'] || ! is_array($x)) {
            return response()->json(['ditemukan' => false, 'pesan' => 'Peserta tidak ditemukan di BPJS ('.($hasil['pesan'] ?: 'tanpa data').'). Lengkapi data secara manual.']);
        }

        $gol = strtoupper(trim((string) ($x['golDarah'] ?? '')));
        $gol = $gol === '0' ? 'O' : $gol; // BPJS kadang mengirim "0" untuk golongan O
        $aktif = ($x['aktif'] ?? false) === true || strtoupper((string) ($x['ketAktif'] ?? '')) === 'AKTIF';
        $faskes = $x['kdProviderPst']['nmProvider'] ?? null;
        $lahir = preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', (string) ($x['tglLahir'] ?? ''), $t) === 1 ? "{$t[3]}-{$t[2]}-{$t[1]}" : '';

        return response()->json([
            'ditemukan' => true,
            'aktif' => $aktif,
            'pesan' => 'Data peserta BPJS terisi otomatis: '.($x['nama'] ?? '').' · '.($aktif ? 'AKTIF' : ($x['ketAktif'] ?? 'TIDAK AKTIF')).($faskes ? " · Faskes {$faskes}" : '').'. Periksa kembali, lalu lengkapi tempat lahir dan alamat.',
            // Nama, jenis kelamin, tanggal lahir, dan golongan darah selalu ditimpa; sisanya hanya mengisi kolom kosong.
            'paksa' => array_filter([
                'nama' => trim((string) ($x['nama'] ?? '')),
                'jk' => in_array($x['sex'] ?? '', ['L', 'P'], true) ? $x['sex'] : '',
                'tgl_lahir' => $lahir,
                'gol_darah' => in_array($gol, ['A', 'B', 'AB', 'O'], true) ? $gol : '',
            ]),
            'isi' => array_filter([
                'no_bpjs' => trim((string) ($x['noKartu'] ?? '')),
                'nik' => trim((string) ($x['noKTP'] ?? '')),
                'telepon' => trim((string) ($x['noHP'] ?? '')),
            ]),
        ]);
    }

    /** Cari pasien di SatuSehat (Kemenkes): lewat NIK, atau nama + tanggal lahir + jenis kelamin. */
    public function satusehat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nik' => ['nullable', 'regex:/^\d{16}$/'], 'nama' => ['nullable', 'string', 'max:150'],
            'tgl_lahir' => ['nullable', 'date_format:Y-m-d'], 'jk' => ['nullable', 'in:L,P'],
        ]);

        $integrasi = Integrasi::untuk('satusehat');

        if (! $integrasi->exists || ($integrasi->pengaturan['status'] ?? '') !== 'Aktif') {
            return response()->json(['pesan' => 'Status SatuSehat masih Nonaktif. Aktifkan di Konfigurasi → Pengaturan → SatuSehat.'], 422);
        }

        $hasil = SatuSehatPasien::cari($integrasi, $data);

        if (isset($hasil['galat'])) {
            return response()->json(['pesan' => 'Cek SatuSehat: '.$hasil['galat']], 422);
        }

        $temuan = $hasil['pasien'];

        if (count($temuan) === 0) {
            return response()->json(['ditemukan' => false, 'pesan' => 'Pasien tidak ditemukan di SatuSehat. Lengkapi data secara manual.']);
        }

        if (count($temuan) > 1) {
            return response()->json(['ditemukan' => false, 'pesan' => 'SatuSehat menemukan '.count($temuan).' pasien dengan nama, tanggal lahir & jenis kelamin yang sama (NIK disamarkan), sehingga tidak diisi otomatis. Isi NIK / No. BPJS agar data terisi pasti.']);
        }

        $x = $temuan[0];
        // Kode wilayah SatuSehat (desa, 10 digit) dipecah menjadi provinsi → desa; dipakai hanya bila ada di tabel wilayah.
        $desa = (string) ($x['desa'] ?? '');
        $rantai = preg_match('/^\d{10}$/', $desa) === 1 ? Wilayah::rantai($desa) : [];

        return response()->json([
            'ditemukan' => true,
            'ihs' => $x['ihs'],
            'pesan' => 'Ditemukan di SatuSehat: '.$x['nama'].($x['ihs'] ? ' · IHS '.$x['ihs'] : '').'.',
            'isi' => array_filter([
                'nik' => preg_match('/^\d{16}$/', (string) $x['nik']) === 1 ? $x['nik'] : '', // biasanya disamarkan, maka dilewati
                'telepon' => $x['telepon'],
                'alamat' => $x['alamat'],
                'rt' => $x['rt'],
                'rw' => $x['rw'],
            ]),
            'wilayah' => count($rantai) === 4 ? $rantai : [],
        ]);
    }
}
