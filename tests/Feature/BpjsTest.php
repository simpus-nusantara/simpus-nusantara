<?php

use App\Bpjs\BpjsClient;
use App\Enums\Peran;
use App\Models\AuditLog;
use App\Models\Integrasi;
use App\Models\Nakes;
use App\Models\Poli;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// LZString.compressToEncodedURIComponent('{"nama":"Budi","kode":"001"}')
const LZ_CONTOH = 'N4IgdghgthIFwgEIFcAmBLEAaEBrA9qgKbwgAMZAjCAL5A';

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->admin = User::factory()->create(['peran' => Peran::Admin]);
    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    $this->actingAs($this->admin)->withSession(['masuk_pada' => now()->timestamp]);
});

function pengaturanBpjs(array $isi = []): array
{
    return ['status' => 'Aktif', 'environment' => 'Development', 'kode_ppk' => '0499B001',
        'rahasia' => array_fill_keys(array_keys(Integrasi::SPEC['bpjs']['rahasia']), 'rahasia-uji'), ...$isi];
}

function balasBpjs(array $daftar): array
{
    return ['metaData' => ['code' => 200, 'message' => 'OK'], 'response' => ['list' => $daftar]];
}

test('respons terenkripsi BPJS didekripsi lewat paket bridging', function () {
    $this->put('/konfigurasi/bpjs', pengaturanBpjs());
    Http::fake(function (Request $r) {
        $kunci = hash('sha256', 'rahasia-ujirahasia-uji'.$r->header('X-Timestamp')[0], true);

        return Http::response(['metaData' => ['code' => 200, 'message' => 'OK'], 'response' => openssl_encrypt(LZ_CONTOH, 'aes-256-cbc', $kunci, 0, substr($kunci, 0, 16))]);
    });

    expect(BpjsClient::buat()->panggil('pcare', 'poli/fktp/0/1')['isi'])->toBe(['nama' => 'Budi', 'kode' => '001']);
});

test('badan non-JSON dari BPJS tidak dianggap berhasil', function () {
    $this->put('/konfigurasi/bpjs', pengaturanBpjs());
    Http::fake(['*' => Http::response('<html>galat</html>', 200)]);

    expect(BpjsClient::buat()->panggil('antrol', 'ref/poli/tanggal/2026-12-09')['ok'])->toBeFalse();
});

test('rahasia disimpan terenkripsi, tidak dikirim ke halaman, dan tidak masuk log', function () {
    $this->put('/konfigurasi/bpjs', pengaturanBpjs(['rahasia' => []]))->assertSessionHasErrors('rahasia.secret_key');
    $this->put('/konfigurasi/bpjs', pengaturanBpjs())->assertSessionHasNoErrors();
    $this->put('/konfigurasi/bpjs', pengaturanBpjs(['rahasia' => ['secret_key' => '']]))->assertSessionHasNoErrors();

    expect(DB::table('integrasi')->value('rahasia'))->not->toContain('rahasia-uji')
        ->and(Integrasi::untuk('bpjs')->rahasia['secret_key'])->toBe('rahasia-uji')
        ->and(AuditLog::all()->toJson())->not->toContain('rahasia-uji');
    $this->get('/konfigurasi/bpjs')->assertOk()->assertDontSee('rahasia-uji')->assertSee(Integrasi::MASK);
    $this->put('/konfigurasi/bpjs', pengaturanBpjs(['rahasia' => ['secret_key' => Integrasi::MASK]]));
    expect(Integrasi::untuk('bpjs')->rahasia['secret_key'])->toBe('rahasia-uji');
    $this->post('/konfigurasi/bpjs/rahasia/secret_key')->assertJson(['nilai' => 'rahasia-uji']);
});

test('referensi poli diterapkan sekali dan header BPJS terkirim', function () {
    $this->put('/konfigurasi/bpjs', pengaturanBpjs());
    Http::fake(['*poli/fktp*' => Http::response(balasBpjs([['kdPoli' => '001', 'nmPoli' => 'Poli Umum', 'poliSakit' => true]]))]);

    $this->getJson('/konfigurasi/bpjs/referensi/poli')->assertJsonPath('baris.0.ada', false);
    $this->post('/konfigurasi/bpjs/referensi/poli')->assertSessionHas('status');
    $this->post('/konfigurasi/bpjs/referensi/poli')->assertSessionHas('status');

    expect(Poli::count())->toBe(1)->and(Poli::first()->only('bpjs', 'awalan'))->toBe(['bpjs' => '001', 'awalan' => 'U']);
    Http::assertSent(fn (Request $r) => $r->hasHeader('X-Signature') && $r->hasHeader('X-Authorization') && str_starts_with($r->url(), 'https://apijkn-dev.bpjs-kesehatan.go.id/pcare-rest-dev/'));
});

test('jadwal HFIS diterapkan ke nakes yang kode BPJS-nya cocok', function () {
    $this->put('/konfigurasi/bpjs', pengaturanBpjs());
    Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'bpjs' => '001', 'jenis' => 'Pelayanan']);
    $dokter = Nakes::create(['nama' => 'dr. Uji', 'profesi' => 'Dokter Umum', 'kode_bpjs' => '777']);
    Http::fake(['*ref/dokter*' => Http::response(balasBpjs([['kodedokter' => 777, 'namadokter' => 'dr. Uji', 'jampraktek' => '08:00-12:00', 'kapasitas' => 20]]))]);

    $this->post('/konfigurasi/bpjs/hfis', ['nakes' => $dokter->id])->assertSessionHas('status');

    expect($dokter->jadwal()->count())->toBe(7)->and($dokter->jadwal()->first()->only('mulai', 'kuota'))->toBe(['mulai' => '08:00', 'kuota' => 20]);
});

test('bridging nonaktif tidak menghubungi BPJS', function () {
    $this->getJson('/konfigurasi/bpjs/referensi/poli')->assertUnprocessable();
    Http::assertNothingSent();
});

test('puskesmas lain tidak memakai kredensial kita', function () {
    $this->put('/konfigurasi/bpjs', pengaturanBpjs());
    $lain = User::factory()->create(['peran' => Peran::Admin]);
    Context::add('puskesmas_id', $lain->puskesmas_id);

    $this->actingAs($lain)->post('/konfigurasi/bpjs/rahasia/secret_key')->assertNotFound();
    $this->getJson('/konfigurasi/bpjs/referensi/poli')->assertUnprocessable();
});

test('rahasia tidak tersimpan di sesi saat validasi gagal', function () {
    $this->put('/konfigurasi/bpjs', pengaturanBpjs(['kode_ppk' => '']))->assertSessionHasErrors('kode_ppk');

    expect(json_encode(session()->all()))->not->toContain('rahasia-uji');
});

test('pengaturan SatuSehat disimpan dan diuji dengan token lalu Organization', function () {
    $isi = ['status' => 'Aktif', 'environment' => 'Staging', 'organization_id' => '100117168'];
    $this->put('/konfigurasi/satusehat', $isi)->assertSessionHasErrors(['rahasia.client_id', 'rahasia.secret_key']);
    $this->put('/konfigurasi/satusehat', [...$isi, 'rahasia' => ['client_id' => 'id-uji', 'secret_key' => 'kunci-uji']])->assertSessionHasNoErrors();
    Http::fake([
        '*accesstoken*' => Http::response(['access_token' => 'token-uji']),
        '*Organization/100117168' => Http::response(['name' => 'Puskesmas Uji']),
    ]);

    $this->postJson('/konfigurasi/satusehat/uji')->assertOk()->assertJsonPath('langkah.0.ok', true)->assertJsonPath('langkah.1.pesan', 'Organization ditemukan: Puskesmas Uji');
    $this->get('/konfigurasi/satusehat')->assertOk()->assertDontSee('kunci-uji');
    $this->get('/modul/konfigurasi')->assertOk()->assertSee('Pengaturan SatuSehat');
});

test('uji koneksi BPJS dibalas JSON, termasuk saat belum diisi', function () {
    $this->postJson('/konfigurasi/bpjs/uji')->assertUnprocessable()->assertJsonStructure(['message']);

    $this->put('/konfigurasi/bpjs', pengaturanBpjs());
    Http::fake(['*' => Http::response(balasBpjs([]))]);

    $this->postJson('/konfigurasi/bpjs/uji')->assertOk()->assertJsonPath('langkah.0.nama', 'PCare FKTP')->assertJsonPath('langkah.1.ok', true);
});

test('jadwal HFIS ditampilkan per poli untuk 7 hari sejak hari ini', function () {
    $this->put('/konfigurasi/bpjs', pengaturanBpjs());
    $poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'bpjs' => '001', 'jenis' => 'Pelayanan']);
    Http::fake(['*ref/dokter*' => Http::response(balasBpjs([['kodedokter' => 777, 'namadokter' => 'dr. Uji', 'jampraktek' => '08:00-12:50', 'kapasitas' => 48]]))]);

    $j = $this->getJson('/konfigurasi/bpjs/hfis')->assertOk()->assertJsonPath('poli.0.nama', 'Poli Umum')->json();

    expect($j['sesi'])->toHaveCount(7)->and($j['sesi'][0])->toMatchArray(['poli_id' => $poli->id, 'tanggal' => now()->toDateString(), 'kuota' => 48])
        ->and(collect($j['sesi'])->pluck('hari')->unique())->toHaveCount(7);
});

test('data peserta BPJS dipakai mengisi form pasien', function () {
    $this->put('/konfigurasi/bpjs', pengaturanBpjs());
    Http::fake(['*peserta/nik/3201010101900001' => Http::response(['metaData' => ['code' => 200, 'message' => 'OK'], 'response' => [
        'noKartu' => '0001234567890', 'noKTP' => '3201010101900001', 'nama' => 'SITI', 'sex' => 'P', 'tglLahir' => '01-01-1990',
        'golDarah' => '0', 'noHP' => '0812', 'aktif' => true, 'kdProviderPst' => ['nmProvider' => 'PKM Uji'],
    ]]), '*peserta/nik/3201010101900002' => Http::response(['metaData' => ['code' => 204, 'message' => 'Data tidak ditemukan'], 'response' => null])]);

    $this->getJson('/pendaftaran/pasien/cek/bpjs?oleh=nik&nilai=3201010101900001')->assertOk()
        ->assertJsonPath('ditemukan', true)->assertJsonPath('paksa.tgl_lahir', '1990-01-01')->assertJsonPath('paksa.gol_darah', 'O')
        ->assertJsonPath('isi.no_bpjs', '0001234567890')->assertJsonPath('isi.telepon', '0812');
    $this->getJson('/pendaftaran/pasien/cek/bpjs?oleh=nik&nilai=3201010101900002')->assertOk()->assertJsonPath('ditemukan', false);
    $this->getJson('/pendaftaran/pasien/cek/bpjs?oleh=nik&nilai=12')->assertUnprocessable();
});

test('cek BPJS ditolak bila bridging nonaktif', function () {
    $this->getJson('/pendaftaran/pasien/cek/bpjs?oleh=noka&nilai=0001234567890')->assertUnprocessable();
});

test('data SatuSehat dipakai mengisi alamat dan telepon', function () {
    $this->put('/konfigurasi/satusehat', ['status' => 'Aktif', 'environment' => 'Development', 'organization_id' => 'org-1', 'rahasia' => ['client_id' => 'id-uji', 'secret_key' => 'kunci-uji']]);
    DB::table('wilayah')->updateOrInsert(['kode' => '11'], ['nama' => 'ACEH', 'level' => 1, 'induk' => null]);
    Http::fake([
        '*accesstoken*' => Http::response(['access_token' => 'tok']),
        '*fhir-r4/v1/Patient*' => Http::response(['entry' => [['resource' => ['id' => 'P1', 'name' => [['text' => 'SITI']], 'telecom' => [['system' => 'phone', 'value' => '0812']],
            'address' => [['line' => ['Jl. Melati'], 'extension' => [['url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/administrativeCode', 'extension' => [['url' => 'rt', 'valueCode' => '3'], ['url' => 'rw', 'valueCode' => '5']]]]]]]]]]),
    ]);

    $this->getJson('/pendaftaran/pasien/cek/satusehat?nik=3201010101900001&nama=Siti+Aminah&tgl_lahir=1990-01-01')->assertOk()
        ->assertJsonPath('ditemukan', true)->assertJsonPath('isi.alamat', 'Jl. Melati')->assertJsonPath('isi.rt', '003')->assertJsonPath('isi.rw', '005')->assertJsonPath('isi.telepon', '0812');
});

test('pencarian SatuSehat dengan NIK hanya memakai NIK', function () {
    $this->put('/konfigurasi/satusehat', ['status' => 'Aktif', 'environment' => 'Development', 'organization_id' => 'org-1', 'rahasia' => ['client_id' => 'id-uji', 'secret_key' => 'kunci-uji']]);
    Http::fake(['*accesstoken*' => Http::response(['access_token' => 'tok']), '*fhir-r4/v1/Patient*' => Http::response(['entry' => []])]);

    $this->getJson('/pendaftaran/pasien/cek/satusehat?nik=3201010101900001&nama=Siti+Aminah&tgl_lahir=1990-01-01')->assertJsonPath('ditemukan', false);

    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/Patient')
        && $r['identifier'] === 'https://fhir.kemkes.go.id/id/nik|3201010101900001' && ! isset($r['name']));
});

test('sinkronisasi SatuSehat mengisi IHS nakes dari NIK dan tidak menyentuh puskesmas lain', function () {
    $this->put('/konfigurasi/satusehat', ['status' => 'Aktif', 'environment' => 'Development', 'organization_id' => 'org-1', 'rahasia' => ['client_id' => 'id-uji', 'secret_key' => 'kunci-uji']]);
    $ada = Nakes::create(['nama' => 'dr. Ada', 'profesi' => 'Dokter Umum', 'nik' => '3201010101900001', 'str' => 'S1', 'str_exp' => '2030-01-01']);
    $tidak = Nakes::create(['nama' => 'dr. Tidak', 'profesi' => 'Dokter Umum', 'nik' => '3201010101900002', 'str' => 'S2', 'str_exp' => '2030-01-01']);
    $tanpaNik = Nakes::create(['nama' => 'dr. Tanpa', 'profesi' => 'Dokter Umum', 'str' => 'S3', 'str_exp' => '2030-01-01']);
    Http::fake([
        '*accesstoken*' => Http::response(['access_token' => 'tok']),
        '*Practitioner*3201010101900001' => Http::response(['entry' => [['resource' => ['id' => 'N10000001']]]]),
        '*Practitioner*' => Http::response(['entry' => []]),
    ]);

    $this->post('/konfigurasi/nakes/satusehat')->assertSessionHas('status', 'IHS SatuSehat: 1 nakes terhubung, 1 tidak ditemukan, 1 belum punya NIK.');
    expect($ada->fresh()->ihs)->toBe('N10000001')->and($tidak->fresh()->ihs)->toBeNull()->and($tanpaNik->fresh()->ihs)->toBeNull();
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'Practitioner') && $r['identifier'] === 'https://fhir.kemkes.go.id/id/nik|3201010101900001');
    $this->get('/konfigurasi/nakes')->assertOk()->assertSee('N10000001');

    $lain = User::factory()->create(['peran' => Peran::Admin]);
    $this->actingAs($lain)->withSession(['masuk_pada' => now()->timestamp])->get('/konfigurasi/nakes')->assertDontSee('N10000001');
});

test('sinkronisasi SatuSehat ditolak bila integrasi nonaktif', function () {
    $this->post('/konfigurasi/nakes/satusehat')->assertSessionHas('galat');
});
