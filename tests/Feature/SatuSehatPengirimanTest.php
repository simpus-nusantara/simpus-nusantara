<?php

use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Jobs\KirimSatuSehatJob;
use App\Models\Asesmen;
use App\Models\Gudang;
use App\Models\Integrasi;
use App\Models\Kunjungan;
use App\Models\LabKatalog;
use App\Models\LabKatalogParameter;
use App\Models\LabTindakan;
use App\Models\Nakes;
use App\Models\Obat;
use App\Models\Pasien;
use App\Models\Pemeriksaan;
use App\Models\Poli;
use App\Models\Registrasi;
use App\Models\SatuSehatResource;
use App\Models\Tarif;
use App\Models\User;
use App\SatuSehat\Client;
use App\SatuSehat\Pasien as SatuSehatPasien;
use App\SatuSehat\PengirimKunjungan;
use App\SatuSehat\Token;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->admin = User::factory()->create(['peran' => Peran::Admin]);
    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    $this->actingAs($this->admin)->withSession(['masuk_pada' => now()->timestamp]);
});

function aktifkanSatuSehat(): void
{
    Integrasi::updateOrCreate(['jenis' => 'satusehat'], [
        'pengaturan' => ['status' => 'Aktif', 'environment' => 'Staging', 'organization_id' => '100117168'],
        'rahasia' => ['client_id' => 'client-uji', 'secret_key' => 'secret-uji'],
    ]);
}

function siapkanDataKlinisLengkap(User $admin): array
{
    DB::table('wilayah')->insertOrIgnore([
        ['kode' => '32', 'nama' => 'Jawa Barat', 'level' => 1, 'induk' => null],
        ['kode' => '3201', 'nama' => 'Kab. Bogor', 'level' => 2, 'induk' => '32'],
        ['kode' => '320101', 'nama' => 'Cibinong', 'level' => 3, 'induk' => '3201'],
        ['kode' => '3201010001', 'nama' => 'Ciriung', 'level' => 4, 'induk' => '320101'],
    ]);
    DB::table('icd10')->insertOrIgnore([
        ['kode' => 'J06.9', 'nama_en' => 'Acute upper respiratory infection', 'nama_id' => 'ISPA Akut'],
    ]);
    DB::table('icd9')->insertOrIgnore([
        ['kode' => '89.03', 'nama_pendek' => 'Interview/eval', 'nama' => 'Interview and evaluation, described as comprehensive'],
    ]);

    $gudang = Gudang::create(['kode' => 'GDG-01', 'nama' => 'Gudang Farmasi']);
    $poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sakit', 'gudang_id' => $gudang->id]);
    $dokter = Nakes::create(['nama' => 'dr. Budi', 'nik' => '3201010101800001', 'profesi' => 'Dokter', 'ihs' => '10009990001', 'poli_id' => $poli->id]);
    $pasien = Pasien::create([
        'no_rm' => 'RM-900001',
        'nik' => '3201010101900001',
        'nama' => 'Siti Aminah',
        'jk' => 'P',
        'tempat_lahir' => 'Bogor',
        'tgl_lahir' => '1990-01-01',
        'alamat' => 'Jl. Melati 1',
        'wilayah_kode' => '3201010001',
        'jaminan' => 'Umum',
    ]);
    $obat = Obat::create([
        'kode' => 'OBT-001',
        'kfa' => '93001019',
        'nama' => 'Paracetamol 500 mg Tablet',
        'sediaan' => 'Tablet',
        'tipe' => 'Obat',
        'satuan_besar' => 'Box',
        'isi' => 100,
        'satuan_kecil' => 'Tablet',
        'stok_minimum' => 0,
    ]);
    Tarif::create([
        'kode' => 'TDK-001',
        'icd9' => '89.03',
        'nama' => 'Konsultasi Dokter Umum',
        'kategori' => 'Tindakan',
        'sarana' => 10000,
        'pelayanan' => 5000,
    ]);
    LabKatalog::create([
        'kode' => 'HEM-002',
        'nama' => 'Hemoglobin (Hb)',
        'kelompok' => 'Hematologi',
        'spesimen' => 'Darah EDTA',
        'loinc_kode' => '718-7',
        'versi' => 1,
    ]);
    LabKatalogParameter::create([
        'katalog_kode' => 'HEM-002',
        'urut' => 1,
        'nama' => 'Hemoglobin',
        'satuan' => 'g/dL',
        'rujukan' => '12,0-15,0',
        'loinc_kode' => '718-7',
    ]);
    LabTindakan::create([
        'katalog_kode' => 'HEM-002',
        'kode' => 'HEM-002',
        'nama' => 'Hemoglobin (Hb)',
        'kelompok' => 'Hematologi',
        'spesimen' => 'Darah EDTA',
        'tarif' => 15000,
    ]);

    $registrasi = Registrasi::create([
        'pasien_id' => $pasien->id,
        'tanggal' => today()->toDateString(),
        'no_registrasi' => 'REG-001',
        'jaminan' => 'Umum',
        'pj_nama' => 'Penanggung Jawab',
        'pj_hubungan' => 'Pasien Sendiri',
    ]);
    Asesmen::create([
        'registrasi_id' => $registrasi->id,
        'pasien_id' => $pasien->id,
        'nakes_id' => $dokter->id,
        'suhu' => 36.7,
        'saturasi_oksigen' => 98,
        'kesadaran' => 'Compos mentis',
        'tinggi_badan' => 160,
        'berat_badan' => 55,
        'sistole' => 120,
        'diastole' => 80,
        'respiratory_rate' => 20,
        'heart_rate' => 82,
    ]);
    $kunjungan = Kunjungan::create([
        'registrasi_id' => $registrasi->id,
        'pasien_id' => $pasien->id,
        'poli_id' => $poli->id,
        'nakes_id' => $dokter->id,
        'tanggal' => today()->toDateString(),
        'no_antrean' => 'A-001',
        'jaminan' => 'Umum',
        'pj_nama' => 'Penanggung Jawab',
        'pj_hubungan' => 'Pasien Sendiri',
        'keluhan' => 'Demam 2 hari',
        'tahap' => TahapKunjungan::Selesai,
    ]);
    Pemeriksaan::create([
        'kunjungan_id' => $kunjungan->id,
        'pasien_id' => $pasien->id,
        'keluhan_utama' => 'Demam 2 hari',
        'diagnosa' => [['kode' => 'J06.9', 'nama' => 'ISPA Akut', 'jenis' => 'Primer']],
        'tindakan' => [['kode' => 'TDK-001', 'icd9' => '89.03', 'nama' => 'Konsultasi Dokter Umum', 'tarif' => 15000, 'qty' => 1]],
        'resep' => [['obat_id' => $obat->id, 'kode' => 'OBT-001', 'nama' => $obat->nama, 'qty' => 10, 'aturan' => '3 x 1']],
        'lab_order' => [[
            'kode' => 'HEM-002',
            'nama' => 'Hemoglobin (Hb)',
            'permintaan' => 1,
            'status' => 'Selesai',
            'parameter' => [['nama' => 'Hemoglobin', 'satuan' => 'g/dL', 'rujukan' => '12,0-15,0', 'hasil' => '13.2', 'flag' => 'N']],
        ]],
        'terkunci' => true,
        'obat_diserahkan_at' => now(),
        'petugas_farmasi_id' => $dokter->id,
        'status_pulang' => 'Berobat Jalan',
        'pemberi_layanan_id' => $dokter->id,
        'prognosa' => Pemeriksaan::PROGNOSA[0],
        'masuk_at' => now()->subMinutes(20),
        'pulang_at' => now(),
    ]);

    return compact('kunjungan', 'pasien', 'poli', 'gudang', 'obat');
}

test('pipeline mengirim 11 resource klinis beserta Location sesuai urutan DAG dan idempoten saat diulang', function () {
    aktifkanSatuSehat();
    ['kunjungan' => $kunjungan, 'pasien' => $pasien] = siapkanDataKlinisLengkap($this->admin);

    $urutan = [];
    $seq = 0;

    Http::fake(function (Request $r) use (&$urutan, &$seq) {
        $url = $r->url();

        if (str_contains($url, 'accesstoken')) {
            return Http::response(['access_token' => 'token-satusehat-uji']);
        }

        if ($r->method() === 'GET' && str_contains($url, '/Patient')) {
            $urutan[] = 'GET:Patient';

            return Http::response(['entry' => [['resource' => ['id' => 'P10000000001', 'name' => [['text' => 'Siti Aminah']]]]]]);
        }

        $path = parse_url($url, PHP_URL_PATH) ?: '';
        $segmen = array_values(array_filter(explode('/', $path)));
        $resource = $r->method() === 'PUT' ? ($segmen[count($segmen) - 2] ?? 'Unknown') : end($segmen);
        $urutan[] = "{$r->method()}:{$resource}";

        return Http::response(['id' => strtolower((string) $resource).'-uuid-'.(++$seq)], 201);
    });

    $hasil = (new PengirimKunjungan(Client::buat()))->kirim($kunjungan);

    expect($hasil['gagal'])->toBe(0)
        ->and($hasil['dilewati'])->toBe(0)
        ->and($pasien->fresh()->ihs)->toBe('P10000000001');

    // Verifikasi semua 11 resource klinis + Location terkirim dan terurut
    expect($urutan)->toContain(
        'GET:Patient',
        'POST:Location',
        'POST:Encounter',
        'POST:Observation',
        'POST:Condition',
        'POST:Procedure',
        'POST:ServiceRequest',
        'POST:Specimen',
        'POST:DiagnosticReport',
        'POST:Medication',
        'POST:MedicationRequest',
        'POST:MedicationDispense',
        'POST:ClinicalImpression',
        'PUT:Encounter',
    );

    expect(array_search('POST:Encounter', $urutan, true))
        ->toBeLessThan(array_search('POST:Condition', $urutan, true))
        ->and(array_search('POST:ServiceRequest', $urutan, true))
        ->toBeLessThan(array_search('POST:Specimen', $urutan, true))
        ->and(array_search('POST:Specimen', $urutan, true))
        ->toBeLessThan(array_search('POST:DiagnosticReport', $urutan, true))
        ->and(array_search('POST:Medication', $urutan, true))
        ->toBeLessThan(array_search('POST:MedicationRequest', $urutan, true))
        ->and(array_search('POST:MedicationRequest', $urutan, true))
        ->toBeLessThan(array_search('POST:MedicationDispense', $urutan, true))
        ->and(array_search('POST:Condition', $urutan, true))
        ->toBeLessThan(array_search('PUT:Encounter', $urutan, true));

    $jumlahHttpPertama = count($urutan);
    $jumlahRekam = SatuSehatResource::query()->where('status', SatuSehatResource::STATUS_TERKIRIM)->count();
    expect($jumlahRekam)->toBeGreaterThanOrEqual(19);

    // Panggilan kedua harus idempoten (tidak ada POST/PUT baru)
    $hasilKedua = (new PengirimKunjungan(Client::buat()))->kirim($kunjungan->fresh());
    expect($hasilKedua['terkirim'])->toBe(0)
        ->and($hasilKedua['gagal'])->toBe(0)
        ->and(count($urutan))->toBe($jumlahHttpPertama);
});

test('client menyegarkan token saat 401 dan mencatat galat OperationOutcome pada 422', function () {
    aktifkanSatuSehat();
    ['kunjungan' => $kunjungan] = siapkanDataKlinisLengkap($this->admin);
    $kunjungan->pasien->update(['ihs' => 'P10000000002']);
    $kunjungan->poli->update(['location_id' => 'LOC-001']);

    $percobaanEncounter = 0;

    Http::fake(function (Request $r) use (&$percobaanEncounter) {
        if (str_contains($r->url(), 'accesstoken')) {
            return Http::response(['access_token' => 'token-baru']);
        }
        if (str_ends_with($r->url(), '/Encounter')) {
            $percobaanEncounter++;
            if ($percobaanEncounter === 1) {
                return Http::response(['issue' => [['diagnostics' => 'Invalid token']]], 401);
            }

            return Http::response(['issue' => [['diagnostics' => 'Subject not valid']]], 422);
        }

        return Http::response([], 200);
    });

    $hasil = (new PengirimKunjungan(Client::buat()))->kirim($kunjungan);

    expect($percobaanEncounter)->toBe(2)
        ->and($hasil['gagal'])->toBe(1)
        ->and(SatuSehatResource::query()->where('resource_type', 'Encounter')->value('pesan_galat'))->toBe('Subject not valid');
});

test('simpan pasien menyimpan IHS dan alur klinis menjadwalkan KirimSatuSehatJob saat SatuSehat aktif', function () {
    Queue::fake();
    aktifkanSatuSehat();

    ['kunjungan' => $kunjungan, 'pasien' => $pasien, 'obat' => $obat] = siapkanDataKlinisLengkap($this->admin);

    // 1. Pasien baru menyimpan ihs
    $this->post('/pendaftaran/pasien', [
        'nama' => 'Pasien IHS',
        'nik' => '3201010101910002',
        'ihs' => 'P10009998887',
        'jk' => 'L',
        'tempat_lahir' => 'Bogor',
        'tgl_lahir' => '1991-01-01',
        'alamat' => 'Jl. Kenanga',
        'wilayah_kode' => '3201010001',
    ])->assertSessionHasNoErrors();

    expect(Pasien::query()->where('nik', '3201010101910002')->value('ihs'))->toBe('P10009998887');

    // 2. Asesmen -> dispatch job
    $kunjunganAsesmen = Kunjungan::create([
        'registrasi_id' => $kunjungan->registrasi_id,
        'pasien_id' => $pasien->id,
        'poli_id' => $kunjungan->poli_id,
        'nakes_id' => $kunjungan->nakes_id,
        'tanggal' => today()->toDateString(),
        'no_antrean' => 'A-002',
        'jaminan' => 'Umum',
        'pj_nama' => 'Penanggung Jawab',
        'pj_hubungan' => 'Pasien Sendiri',
        'keluhan' => 'Batuk',
        'tahap' => TahapKunjungan::Asesmen,
    ]);

    $this->put("/antrean/{$kunjunganAsesmen->id}/asesmen", [
        'keluhan' => 'Batuk berdahak',
        'suhu' => 36.8,
        'kesadaran' => 'Compos mentis',
        'tinggi_badan' => 165,
        'berat_badan' => 60,
        'sistole' => 110,
        'diastole' => 70,
        'respiratory_rate' => 18,
        'heart_rate' => 78,
    ])->assertSessionHasNoErrors();

    Queue::assertPushed(KirimSatuSehatJob::class, fn (KirimSatuSehatJob $job): bool => $job->kunjunganId === $kunjunganAsesmen->id);

    // 3. Pemeriksaan selesai -> dispatch job
    $kunjunganPeriksa = Kunjungan::create([
        'registrasi_id' => $kunjungan->registrasi_id,
        'pasien_id' => $pasien->id,
        'poli_id' => $kunjungan->poli_id,
        'nakes_id' => $kunjungan->nakes_id,
        'tanggal' => today()->toDateString(),
        'no_antrean' => 'A-003',
        'jaminan' => 'Umum',
        'pj_nama' => 'Penanggung Jawab',
        'pj_hubungan' => 'Pasien Sendiri',
        'keluhan' => 'Pusing',
        'tahap' => TahapKunjungan::Diperiksa,
    ]);

    $this->put("/pemeriksaan/{$kunjunganPeriksa->id}", [
        'aksi' => 'selesai',
        'keluhan_utama' => 'Pusing berputar',
        'status_pulang' => 'Berobat Jalan',
        'pemberi_layanan_id' => $kunjungan->nakes_id,
        'prognosa' => Pemeriksaan::PROGNOSA[0],
        'pulang_tgl' => today()->toDateString(),
        'pulang_jam' => '10:00',
        'diagnosa' => [['kode' => 'J06.9']],
        'resep' => [['obat_id' => $obat->id, 'qty' => 6, 'aturan' => '3 x 1']],
    ])->assertSessionHasNoErrors();

    Queue::assertPushed(KirimSatuSehatJob::class, fn (KirimSatuSehatJob $job): bool => $job->kunjunganId === $kunjunganPeriksa->id);

    // 4. Serah obat farmasi -> dispatch job
    $pemeriksaanBaru = Pemeriksaan::query()->where('kunjungan_id', $kunjunganPeriksa->id)->firstOrFail();
    $this->post("/farmasi/resep-masuk/{$pemeriksaanBaru->id}/serah")->assertSessionHasNoErrors();

    Queue::assertPushed(KirimSatuSehatJob::class, 3);
});

test('dashboard monitoring menampilkan 19 kartu FHIR dan terisolasi antar puskesmas', function () {
    aktifkanSatuSehat();
    ['kunjungan' => $kunjungan] = siapkanDataKlinisLengkap($this->admin);

    SatuSehatResource::create([
        'kunjungan_id' => $kunjungan->id,
        'resource_type' => 'Encounter',
        'sumber_type' => 'kunjungan',
        'sumber_id' => $kunjungan->id,
        'sub_kunci' => '',
        'satusehat_id' => 'ENC-AAA-111',
        'status' => SatuSehatResource::STATUS_TERKIRIM,
        'terkirim_at' => now()->utc(),
    ]);
    // Controller memakai UTC untuk rentang tanggal, sedangkan tes memakai zona WIB; samakan agar tidak gagal setelah pukul 17.00 WIB.
    SatuSehatResource::query()->toBase()->update(['updated_at' => now()->utc(), 'created_at' => now()->utc()]);

    $this->get('/konfigurasi/satusehat-monitoring')
        ->assertOk()
        ->assertSee('Ringkasan transaksi FHIR')
        ->assertSee('Encounter')
        ->assertSee('EpisodeOfCare')
        ->assertSee('MedicationStatement')
        ->assertSee('ENC-AAA-111');

    // Puskesmas lain tidak dapat melihat log maupun mengirim ulang kunjungan milik Puskesmas A
    $adminLain = User::factory()->create(['peran' => Peran::Admin]);
    Context::add('puskesmas_id', $adminLain->puskesmas_id);

    $this->actingAs($adminLain)
        ->get('/konfigurasi/satusehat-monitoring')
        ->assertOk()
        ->assertDontSee('ENC-AAA-111');

    $this->actingAs($adminLain)
        ->post("/konfigurasi/satusehat-monitoring/kunjungan/{$kunjungan->id}")
        ->assertNotFound();

    // Peran non-konfigurasi ditolak
    $loket = User::factory()->create(['peran' => Peran::Loket, 'puskesmas_id' => $this->admin->puskesmas_id]);
    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    $this->actingAs($loket)->get('/konfigurasi/satusehat-monitoring')->assertForbidden();
});

test('pencarian pasien SatuSehat mengulang dengan token baru saat token cache ditolak 401', function () {
    $integrasi = Integrasi::create(['jenis' => 'satusehat', 'pengaturan' => ['status' => 'Aktif', 'environment' => 'Development', 'organization_id' => 'ORG1'], 'rahasia' => ['client_id' => 'c', 'secret_key' => 's']]);
    Cache::put(Token::kunci($integrasi), 'token-basi', 600);

    Http::fake(function ($request) {
        if (str_contains($request->url(), 'accesstoken')) {
            return Http::response(['access_token' => 'token-baru']);
        }

        return $request->hasHeader('Authorization', 'Bearer token-baru')
            ? Http::response(['entry' => []])
            : Http::response(['issue' => [['details' => ['text' => 'Invalid Access Token.']]]], 401);
    });

    expect(SatuSehatPasien::cari($integrasi, ['nik' => '3602186801980001']))->toBe(['pasien' => []]);
});

test('pencarian pasien SatuSehat mengirim NIK bersama nama, tanggal lahir & jenis kelamin, lalu jatuh ke NIK saja bila kosong', function () {
    $integrasi = Integrasi::create(['jenis' => 'satusehat', 'pengaturan' => ['status' => 'Aktif', 'environment' => 'Development', 'organization_id' => 'ORG1'], 'rahasia' => ['client_id' => 'c', 'secret_key' => 's']]);
    $kueri = [];

    Http::fake(function ($request) use (&$kueri) {
        if (str_contains($request->url(), 'accesstoken')) {
            return Http::response(['access_token' => 't']);
        }
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);
        $kueri[] = array_keys($q);

        return Http::response(['entry' => isset($q['name']) ? [] : [['resource' => ['id' => 'IHS1']]]]);
    });

    $hasil = SatuSehatPasien::cari($integrasi, ['nik' => '3602186801980001', 'nama' => 'SITI ROSITA', 'tgl_lahir' => '1998-01-28', 'jk' => 'P']);

    expect($kueri)->toBe([['name', 'birthdate', 'gender', 'identifier'], ['identifier']])
        ->and($hasil['pasien'][0]['ihs'])->toBe('IHS1');
});
