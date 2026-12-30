<?php

use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Models\AuditLog;
use App\Models\Integrasi;
use App\Models\Kunjungan;
use App\Models\Nakes;
use App\Models\Pasien;
use App\Models\Poli;
use App\Models\Registrasi;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->dokter = User::factory()->create(['peran' => Peran::Dokter]);
    $this->actingAs($this->dokter)->withSession(['masuk_pada' => now()->timestamp]);
    Context::add('puskesmas_id', $this->dokter->puskesmas_id);

    Integrasi::updateOrCreate(['jenis' => 'bpjs'], [
        'pengaturan' => ['status' => 'Aktif', 'environment' => 'Development', 'kode_ppk' => '0499B001'],
        'rahasia' => array_fill_keys(array_keys(Integrasi::SPEC['bpjs']['rahasia']), 'rahasia-uji'),
    ]);
    $poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sakit']);
    $this->pasien = Pasien::create(['no_rm' => 'RM-1', 'no_bpjs' => '0001234567890', 'nama' => 'Siti', 'jk' => 'P', 'tgl_lahir' => '1990-01-01', 'jaminan' => 'BPJS']);
    $reg = Registrasi::create(['pasien_id' => $this->pasien->id, 'tanggal' => today()->toDateString(), 'no_registrasi' => 'REG-1', 'jaminan' => 'BPJS', 'pj_nama' => 'Siti', 'pj_hubungan' => 'Pasien Sendiri']);
    $this->kunjungan = Kunjungan::create(['registrasi_id' => $reg->id, 'pasien_id' => $this->pasien->id, 'poli_id' => $poli->id, 'tanggal' => today()->toDateString(), 'no_antrean' => 'A-001',
        'jaminan' => 'BPJS', 'tahap' => TahapKunjungan::Menunggu, 'pj_nama' => 'Siti', 'pj_hubungan' => 'Pasien Sendiri']);
    $this->url = "/pemeriksaan/{$this->kunjungan->id}/icare";
});

function balasanIcare(string $url): array
{
    return ['*/ihs_dev/api/pcare/validate' => Http::response(['metaData' => ['code' => 200, 'message' => 'OK'], 'response' => ['url' => $url]])];
}

test('membuka riwayat i-Care mengarahkan ke BPJS dan tercatat di audit', function () {
    Http::fake(balasanIcare('https://apijkn-dev.bpjs-kesehatan.go.id/ihs/history?token=abc'));

    $this->get($this->url)->assertRedirect('https://apijkn-dev.bpjs-kesehatan.go.id/ihs/history?token=abc');

    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->body() === '{"param":"0001234567890"}'
        && $r->hasHeader('Content-Type', 'application/json') && $r->hasHeader('X-Authorization'));
    expect(AuditLog::where('entitas', 'Riwayat i-Care')->count())->toBe(1);
});

test('akun i-Care dokter pemeriksa dipakai bila sudah diisi', function () {
    Http::fake(balasanIcare('https://apijkn-dev.bpjs-kesehatan.go.id/ihs/history?token=abc'));
    $nakes = Nakes::create(['nama' => 'dr. A', 'profesi' => 'Dokter Umum', 'icare_username' => 'akun-dokter', 'icare_password' => 'sandi-dokter']);
    $this->kunjungan->update(['nakes_id' => $nakes->id]);

    $this->get($this->url)->assertRedirect();

    Http::assertSent(fn (Request $r) => base64_decode(str_replace('Basic ', '', $r->header('X-Authorization')[0])) === 'akun-dokter:sandi-dokter:095');
});

test('tautan di luar domain BPJS dan penolakan BPJS tidak diteruskan', function () {
    Http::fake(balasanIcare('https://jahat.example/?bpjs-kesehatan.go.id'));
    $this->get($this->url)->assertRedirect("/pemeriksaan/{$this->kunjungan->id}")->assertSessionHas('galat');
    expect(AuditLog::where('entitas', 'Riwayat i-Care')->count())->toBe(0);
});

test('pasien tanpa nomor BPJS tidak dikirim ke BPJS', function () {
    $this->pasien->update(['no_bpjs' => null]);
    $this->get($this->url)->assertSessionHas('galat');
    Http::assertNothingSent();
});

test('riwayat i-Care tertutup bagi puskesmas lain dan peran tanpa modul pemeriksaan', function () {
    $lain = User::factory()->create(['peran' => Peran::Dokter]);
    $this->actingAs($lain)->get($this->url)->assertNotFound();

    $loket = User::factory()->create(['peran' => Peran::Loket, 'puskesmas_id' => $this->dokter->puskesmas_id]);
    $this->actingAs($loket)->get($this->url)->assertForbidden();
    Http::assertNothingSent();
});
