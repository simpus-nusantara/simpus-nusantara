<?php

use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Jobs\KirimPcareJob;
use App\Jobs\LengkapiPasienJob;
use App\Models\Integrasi;
use App\Models\Kunjungan;
use App\Models\Nakes;
use App\Models\NakesJadwal;
use App\Models\Pasien;
use App\Models\Poli;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Cache::flush();
    // Siang hari: tanggal UTC dan tanggal setempat puskesmas sama.
    $this->travelTo(today()->setTime(3, 0));
    $this->admin = User::factory()->create(['peran' => Peran::Admin]);
    Context::add('puskesmas_id', $this->admin->puskesmas_id);

    Integrasi::updateOrCreate(['jenis' => 'bpjs'], [
        'pengaturan' => ['status' => 'Aktif', 'environment' => 'Development', 'kode_ppk' => '0499B001', 'mjkn_username' => 'mjkn-uji'],
        'rahasia' => [...array_fill_keys(array_keys(Integrasi::SPEC['bpjs']['rahasia']), 'rahasia-uji'), 'mjkn_password' => 'sandi-mjkn'],
    ]);
    $this->poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sakit', 'bpjs' => '001']);
    $this->dokter = Nakes::create(['nama' => 'dr. Budi', 'profesi' => 'Dokter', 'str' => 'STR-1', 'str_exp' => '2030-01-01', 'kode_bpjs' => '12345', 'poli_id' => $this->poli->id]);
    $this->jadwal = NakesJadwal::create(['nakes_id' => $this->dokter->id, 'poli_id' => $this->poli->id, 'hari' => today()->dayOfWeekIso, 'mulai' => '00:00', 'selesai' => '23:59', 'kuota' => 2]);
    $this->pasien = Pasien::create(['no_rm' => 'RM-1', 'nik' => '3201010101900001', 'no_bpjs' => '0001234567890', 'nama' => 'Siti', 'jk' => 'P', 'tgl_lahir' => '1990-01-01', 'jaminan' => 'BPJS']);
    Context::forget('puskesmas_id');
});

function tokenMjkn(): array
{
    $token = test()->getJson('/api/wsftkp/auth', ['x-username' => 'mjkn-uji', 'x-password' => 'sandi-mjkn'])->assertOk()->json('response.token');

    return ['x-token' => $token];
}

function ambil(array $ubah = []): array
{
    return ['nomorkartu' => '0001234567890', 'nik' => '3201010101900001', 'kodepoli' => '001', 'tanggalperiksa' => today()->toDateString(),
        'kodedokter' => '12345', 'jampraktek' => '00:00-23:59', 'keluhan' => 'Demam', ...$ubah];
}

test('autentikasi: kredensial benar menghasilkan token, salah atau nonaktif ditolak, dan endpoint lain wajib token', function () {
    $this->getJson('/api/wsftkp/auth', ['x-username' => 'mjkn-uji', 'x-password' => 'salah'])->assertStatus(401)->assertJsonPath('metadata.code', 201);
    $this->getJson('/api/wsftkp/auth')->assertStatus(401);
    expect(tokenMjkn()['x-token'])->toHaveLength(64);

    $this->postJson('/api/wsftkp/v2/ambilantrean', ambil())->assertStatus(401)->assertJsonPath('metadata.code', 401);
    $this->postJson('/api/wsftkp/v2/ambilantrean', ambil(), ['x-token' => 'palsu'])->assertStatus(401);

    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    Integrasi::query()->update(['pengaturan' => ['status' => 'Nonaktif', 'environment' => 'Development', 'kode_ppk' => 'x', 'mjkn_username' => 'mjkn-uji']]);
    $this->getJson('/api/wsftkp/auth', ['x-username' => 'mjkn-uji', 'x-password' => 'sandi-mjkn'])->assertStatus(401);
});

test('ambil antrean membuat kunjungan online BPJS bernomor dan menjadwalkan pengiriman antrean ke BPJS', function () {
    Queue::fake();
    $h = tokenMjkn();

    $this->postJson('/api/wsftkp/v2/ambilantrean', ambil(), $h)->assertOk()
        ->assertJsonPath('metadata.code', 200)
        ->assertJsonPath('response.nomorantrean', 'A-001')
        ->assertJsonPath('response.angkaantrean', 1)
        ->assertJsonPath('response.namapoli', 'Poli Umum')
        ->assertJsonPath('response.sisaantrean', '0')
        ->assertJsonPath('response.antreanpanggil', '-');

    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    $k = Kunjungan::first();
    expect($k->tahap)->toBe(TahapKunjungan::Online)->and($k->jenis_daftar)->toBe('Mobile JKN')->and($k->jaminan)->toBe('BPJS')
        ->and($k->pasien_id)->toBe($this->pasien->id)->and($k->no_antrean_bpjs)->toBe('A-001')->and($k->nakes_id)->toBe($this->dokter->id);
    Queue::assertPushed(KirimPcareJob::class, fn ($j) => $j->kunjunganId === $k->id && $j->aksi === 'kirim');
});

test('ambil antrean menolak: ambil ganda, kuota habis, tanggal mundur, jadwal tak cocok, poli atau dokter tak dikenal', function () {
    Queue::fake();
    $h = tokenMjkn();
    $tolak = fn (array $ubah, string $pesan) => $this->postJson('/api/wsftkp/v2/ambilantrean', ambil($ubah), $h)->assertStatus(400)->assertJsonPath('metadata.code', 201)->assertJsonPath('metadata.message', $pesan);

    $tolak(['nomorkartu' => '123'], 'Nomor Kartu Tidak Sesuai');
    $tolak(['tanggalperiksa' => today()->subDay()->toDateString()], 'Tanggal Periksa Tidak Berlaku Mundur');
    $tolak(['kodepoli' => '999'], 'Poli Tidak Ditemukan');
    $tolak(['kodedokter' => '00000'], 'Dokter Tidak Ditemukan');
    $tolak(['jampraktek' => '08:00-09:00'], 'Jadwal Dokter dr. Budi Tersebut Belum tersedia, Silahkan Reschedule Tanggal dan Jam Praktek Lainnya');
    $tolak(['tanggalperiksa' => today()->addDays(2)->toDateString()], 'Tanggal Periksa Tidak Boleh Lebih Dari 1 Hari');

    $this->postJson('/api/wsftkp/v2/ambilantrean', ambil(), $h)->assertOk();
    $tolak([], 'Nomor Antrean Hanya Dapat Diambil 1 Kali Pada Tanggal dan Poli Yang Sama');

    // Kuota 2: pasien kedua lolos, ketiga ditolak.
    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    foreach ([['0002', '3201010101900002'], ['0003', '3201010101900003']] as $i => [$akhir, $nik]) {
        Pasien::create(['no_rm' => "RM-{$akhir}", 'nik' => $nik, 'no_bpjs' => "000123456{$akhir}0", 'nama' => "Pasien {$akhir}", 'jk' => 'L', 'tgl_lahir' => '1980-01-01', 'jaminan' => 'BPJS']);
    }
    Context::forget('puskesmas_id');
    $this->postJson('/api/wsftkp/v2/ambilantrean', ambil(['nomorkartu' => '0001234560020', 'nik' => '3201010101900002']), $h)->assertOk()->assertJsonPath('response.nomorantrean', 'A-002')->assertJsonPath('response.sisaantrean', '1');
    $tolak(['nomorkartu' => '0001234560030', 'nik' => '3201010101900003'], 'Quota Mobile JKN Untuk Tanggal '.today()->toDateString().' Sudah Penuh');
});

test('peserta yang belum ada dibuat dari data kepesertaan PCare saat ambil antrean', function () {
    Queue::fake();
    $h = tokenMjkn();
    Http::fake(['*/peserta/nik/3201010101900099' => Http::response(['metaData' => ['code' => 200, 'message' => 'OK'], 'response' => ['nama' => 'Baru Peserta', 'sex' => 'L', 'tglLahir' => '05-05-1985', 'noHP' => '0813']])]);

    $this->postJson('/api/wsftkp/v2/ambilantrean', ambil(['nomorkartu' => '0009998887776', 'nik' => '3201010101900099']), $h)->assertOk();

    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    $p = Pasien::where('nik', '3201010101900099')->first();
    expect($p->nama)->toBe('Baru Peserta')->and($p->no_bpjs)->toBe('0009998887776')->and($p->tgl_lahir->toDateString())->toBe('1985-05-05')->and($p->no_rm)->toMatch('/^\d{6}$/');
});

test('peserta tidak dikenal BPJS ditolak tanpa membuat data', function () {
    Queue::fake();
    $h = tokenMjkn();
    Http::fake(['*' => Http::response(['metaData' => ['code' => 204, 'message' => 'Data tidak ditemukan']], 200)]);

    $this->postJson('/api/wsftkp/v2/ambilantrean', ambil(['nomorkartu' => '0009998887776', 'nik' => '3201010101900099']), $h)
        ->assertStatus(202)->assertJsonPath('metadata.code', 202)->assertJsonPath('metadata.message', 'Peserta Tidak Ditemukan, Silahkan Daftarkan Peserta Terlebih Dahulu');
    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    expect(Kunjungan::count())->toBe(0)->and(Pasien::where('nik', '3201010101900099')->exists())->toBeFalse();
});

test('status antrean per dokter, sisa antrean peserta, dan batal', function () {
    Queue::fake();
    $h = tokenMjkn();
    $this->postJson('/api/wsftkp/v2/ambilantrean', ambil(), $h)->assertOk();
    $hari = today()->toDateString();

    $this->getJson("/api/wsftkp/v2/antrean/status/001/{$hari}", $h)->assertOk()
        ->assertJsonPath('response.0.namapoli', 'Poli Umum')->assertJsonPath('response.0.totalantrean', 1)->assertJsonPath('response.0.kodedokter', 12345)
        ->assertJsonPath('response.0.jampraktek', '00:00-23:59')->assertJsonPath('response.0.antreanpanggil', '-');
    $this->getJson("/api/wsftkp/v2/antrean/status/999/{$hari}", $h)->assertStatus(400);

    $this->getJson("/api/wsftkp/antrean/sisapeserta/0001234567890/001/{$hari}", $h)->assertOk()
        ->assertJsonPath('response.nomorantrean', 'A-001')->assertJsonPath('response.sisaantrean', '0');
    $this->getJson("/api/wsftkp/antrean/sisapeserta/0001234567891/001/{$hari}", $h)->assertStatus(400)->assertJsonPath('metadata.message', 'Antrean Tidak Ditemukan');

    $this->putJson('/api/wsftkp/v2/antrean/batal', ['nomorkartu' => '0001234567890', 'tanggalperiksa' => $hari, 'kodepoli' => '001'], $h)->assertOk()->assertJsonPath('metadata.code', 200);
    $this->putJson('/api/wsftkp/v2/antrean/batal', ['nomorkartu' => '0001234567890', 'tanggalperiksa' => $hari], $h)->assertStatus(400)->assertJsonPath('metadata.message', 'Antrean Tidak Ditemukan atau Sudah Dibatalkan');

    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    expect(Kunjungan::first()->tahap)->toBe(TahapKunjungan::Batal);

    // Antrean batal tidak menghalangi mengambil antrean lagi.
    $this->postJson('/api/wsftkp/v2/ambilantrean', ambil(), $h)->assertOk()->assertJsonPath('response.nomorantrean', 'A-002');
});

test('antrean yang sudah dilayani tidak bisa dibatalkan dari Mobile JKN', function () {
    Queue::fake();
    $h = tokenMjkn();
    $this->postJson('/api/wsftkp/v2/ambilantrean', ambil(), $h)->assertOk();
    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    Kunjungan::query()->update(['tahap' => TahapKunjungan::Menunggu]);
    Context::forget('puskesmas_id');

    $this->putJson('/api/wsftkp/v1/antrean/batal', ['nomorkartu' => '0001234567890', 'tanggalperiksa' => today()->toDateString()], $h)
        ->assertStatus(400)->assertJsonPath('metadata.message', 'Pasien Sudah Dilayani, Antrean Tidak Dapat Dibatalkan');
});

test('daftar peserta baru: validasi, duplikat, dan tersimpan sebagai pasien BPJS', function () {
    Queue::fake([LengkapiPasienJob::class]);
    $h = tokenMjkn();
    $isi = ['nomorkartu' => '0001111222233', 'nik' => '3201010101910001', 'nomorkk' => '3201010101010001', 'nama' => 'Peserta Baru', 'tanggallahir' => '1991-02-03', 'jeniskelamin' => 'L',
        'alamat' => 'Jl. Mawar 2', 'kodeprop' => '32', 'namaprop' => 'JAWA BARAT', 'kodedati2' => '3201', 'namadati2' => 'BOGOR', 'kodekec' => '320101', 'namakec' => 'CIBINONG',
        'kodekel' => '3201010001', 'namakel' => 'CIRIUNG', 'rt' => '01', 'rw' => '02'];

    $this->postJson('/api/wsftkp/peserta', [...$isi, 'alamat' => ''], $h)->assertStatus(400)->assertJsonPath('metadata.message', 'Alamat Belum Diisi');
    $this->postJson('/api/wsftkp/peserta', [...$isi, 'nik' => '123'], $h)->assertStatus(400)->assertJsonPath('metadata.message', 'Format NIK Tidak Sesuai');
    $this->postJson('/api/wsftkp/peserta', $isi, $h)->assertOk()->assertJsonPath('metadata.code', 200);
    $this->postJson('/api/wsftkp/peserta', $isi, $h)->assertStatus(400)->assertJsonPath('metadata.message', 'Data Peserta Sudah Pernah Dientrikan');

    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    $p = Pasien::where('nik', '3201010101910001')->first();
    expect($p->jaminan)->toBe('BPJS')->and($p->no_bpjs)->toBe('0001111222233')->and($p->jk)->toBe('L')->and($p->rt)->toBe('01');
});

test('token satu puskesmas tidak membuka data puskesmas lain', function () {
    $h = tokenMjkn();
    $lain = User::factory()->create(['peran' => Peran::Admin]);
    Context::add('puskesmas_id', $lain->puskesmas_id);
    Poli::create(['nama' => 'Poli Lain', 'awalan' => 'B', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sakit', 'bpjs' => '777']);
    Context::forget('puskesmas_id');

    $this->getJson('/api/wsftkp/v2/antrean/status/777/'.today()->toDateString(), $h)->assertStatus(400)->assertJsonPath('metadata.message', 'Poli Tidak Ditemukan');
});

test('alamat menurut katalog BPJS melayani ambil, status, dan batal', function () {
    $h = tokenMjkn();

    $this->postJson('/api/wsftkp/antrean', ambil(), $h)->assertOk()->assertJsonPath('response.nomorantrean', 'A-001');
    $this->getJson('/api/wsftkp/antrean/status/001/'.today()->toDateString(), $h)->assertOk()->assertJsonPath('response.0.totalantrean', 1);
    $this->putJson('/api/wsftkp/antrean/batal', ['nomorkartu' => '0001234567890', 'kodepoli' => '001', 'tanggalperiksa' => today()->toDateString()], $h)->assertOk();
});

test('tanggal dan jam tutup mengikuti zona waktu puskesmas', function () {
    // Aplikasi asli berjalan di UTC (tes lain disetel Asia/Jakarta).
    config(['app.timezone' => 'UTC']);
    date_default_timezone_set('UTC');
    $this->admin->puskesmas->forceFill(['zona_waktu' => 'Asia/Jakarta'])->save();
    // 18.00 UTC = 01.00 WIB esok harinya.
    $this->travelTo(today()->setTime(18, 0));
    $h = tokenMjkn();
    $besok = today()->addDay();
    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    $this->jadwal->update(['hari' => $besok->dayOfWeekIso]);
    Context::forget('puskesmas_id');

    $this->postJson('/api/wsftkp/v1/ambilantrean', ambil(['tanggalperiksa' => $besok->toDateString()]), $h)->assertOk();
});

function pesertaBaru(): array
{
    return ['nomorkartu' => '0001111222233', 'nik' => '3201010101910001', 'nomorkk' => '3201010101010001', 'nama' => 'Peserta Lengkap', 'tanggallahir' => '1991-02-03', 'jeniskelamin' => 'L',
        'alamat' => 'Jl. Mawar 2', 'kodeprop' => '32', 'namaprop' => 'JAWA BARAT', 'kodedati2' => '3201', 'namadati2' => 'BOGOR', 'kodekec' => '320101', 'namakec' => 'CIBINONG',
        'kodekel' => 'X1', 'namakel' => 'CIRIUNG', 'rt' => '01', 'rw' => '02'];
}

function nyalakanSatuSehatMjkn(string $puskesmasId): void
{
    Context::add('puskesmas_id', $puskesmasId);
    Integrasi::updateOrCreate(['jenis' => 'satusehat'], [
        'pengaturan' => ['status' => 'Aktif', 'environment' => 'Development', 'organization_id' => '100'],
        'rahasia' => ['client_id' => 'id-uji', 'secret_key' => 'rahasia-uji'],
    ]);
    Context::forget('puskesmas_id');
}

test('pasien baru dilengkapi dari BPJS dan SatuSehat tanpa menimpa data kiriman', function () {
    nyalakanSatuSehatMjkn($this->admin->puskesmas_id);
    Http::fake([
        '*/peserta/nik/3201010101910001' => Http::response(['metaData' => ['code' => 200, 'message' => 'OK'], 'response' => ['noKartu' => '0001111222233', 'golDarah' => '0', 'noHP' => '081300000000', 'nama' => 'NAMA LAIN']]),
        '*accesstoken*' => Http::response(['access_token' => 'token-uji', 'expires_in' => 3600]),
        '*/fhir-r4/v1/Patient*' => Http::response(['entry' => [['resource' => ['id' => 'P0123', 'name' => [['text' => 'Peserta']], 'address' => [['line' => ['Jl. Lain']]]]]]]),
    ]);

    $this->postJson('/api/wsftkp/peserta', pesertaBaru(), tokenMjkn())->assertOk();

    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    expect(Pasien::where('nik', '3201010101910001')->first())
        ->nama->toBe('Peserta Lengkap')->alamat->toBe('Jl. Mawar 2')->gol_darah->toBeNull()->telepon->toBe('081300000000')->ihs->toBe('P0123');
});

test('pendaftaran pasien baru tetap berhasil bila BPJS dan SatuSehat tidak bisa dihubungi', function () {
    nyalakanSatuSehatMjkn($this->admin->puskesmas_id);
    Http::fake(fn () => throw new ConnectionException('timeout'));

    $this->postJson('/api/wsftkp/peserta', pesertaBaru(), tokenMjkn())->assertOk();

    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    expect(Pasien::where('nik', '3201010101910001')->first())->not->toBeNull()->ihs->toBeNull();
});
