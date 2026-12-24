<?php

use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Events\PanggilanAntrean;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Poli;
use App\Models\Registrasi;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;

beforeEach(function () {
    $this->withoutVite();
    $this->loket = User::factory()->create(['peran' => Peran::Loket]);
    $this->actingAs($this->loket)->withSession(['masuk_pada' => now()->timestamp]);
    Context::add('puskesmas_id', $this->loket->puskesmas_id);
    // Tanggal mengikuti zona waktu puskesmas, seperti halaman daftar dan layar antrean.
    $this->hari = now($this->loket->puskesmas->zona_waktu)->toDateString();

    $this->poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sakit']);
    $pasien = Pasien::create(['no_rm' => 'RM-0001', 'nama' => 'Budi Santoso', 'jk' => 'L', 'tgl_lahir' => '1990-05-10', 'jaminan' => 'Umum']);
    $reg = Registrasi::create(['pasien_id' => $pasien->id, 'tanggal' => $this->hari, 'no_registrasi' => 'REG-1', 'jaminan' => 'Umum', 'pj_nama' => 'Budi', 'pj_hubungan' => 'Pasien Sendiri']);
    $this->kunjungan = Kunjungan::create([
        'registrasi_id' => $reg->id, 'pasien_id' => $pasien->id, 'poli_id' => $this->poli->id, 'tanggal' => $this->hari, 'no_antrean' => 'A-007',
        'jaminan' => 'Umum', 'keluhan' => 'demam', 'tahap' => TahapKunjungan::Menunggu, 'pj_nama' => 'Budi', 'pj_hubungan' => 'Pasien Sendiri',
    ]);
});

test('ikon panggil tampil di samping nomor antrean yang aktif', function () {
    $this->get('/modul/pendaftaran?tab=3')->assertOk()->assertSee('Panggil antrean A-007');
    $this->kunjungan->update(['tahap' => TahapKunjungan::Selesai]);
    $this->get('/modul/pendaftaran?tab=6')->assertOk()->assertSee('A-007')->assertDontSee('Panggil antrean A-007');
});

test('panggil mencatat waktu tanpa mengubah tahap dan tampil di layar ruang tunggu', function () {
    $token = $this->loket->puskesmas->forceFill(['layar_token' => 'token-uji'])->save() ? 'token-uji' : '';
    $this->get("/layar/{$token}/data")->assertOk()->assertJsonPath('dipanggil', null);

    $this->postJson("/pendaftaran/kunjungan/{$this->kunjungan->id}/panggil")->assertOk()->assertJson(['ok' => true, 'nomor' => 'A-007', 'poli' => 'Poli Umum']);
    expect($this->kunjungan->fresh())->tahap->toBe(TahapKunjungan::Menunggu)->dipanggil_at->not->toBeNull();

    $this->get("/layar/{$token}/data")->assertOk()->assertJsonPath('dipanggil.nomor', 'A-007')->assertJsonPath('dipanggil.poli', 'Poli Umum')
        ->assertJsonPath('dipanggil.nama', 'Budi Santoso')->assertJsonPath('panggilan.0.nama', 'Budi Santoso')->assertJsonStructure(['dipanggil' => ['waktu']]);

    // Panggilan lebih dari 90 detik lalu tidak lagi ditampilkan (kecuali berstatus dipanggil).
    $this->kunjungan->update(['dipanggil_at' => now()->subMinutes(5)]);
    $this->get("/layar/{$token}/data")->assertJsonPath('dipanggil', null)->assertJsonPath('panggilan', [])->assertDontSee('Budi');
});

test('antrean yang sudah selesai atau batal tidak bisa dipanggil, dan perlu hak akses', function () {
    foreach ([TahapKunjungan::Selesai, TahapKunjungan::Batal, TahapKunjungan::Online] as $tahap) {
        $this->kunjungan->update(['tahap' => $tahap]);
        $this->postJson("/pendaftaran/kunjungan/{$this->kunjungan->id}/panggil")->assertStatus(409);
    }
    expect($this->kunjungan->fresh()->dipanggil_at)->toBeNull();

    // Peran lab tidak punya modul pendaftaran maupun antrean.
    $lab = User::factory()->create(['peran' => Peran::Lab, 'puskesmas_id' => $this->loket->puskesmas_id]);
    $this->actingAs($lab)->postJson("/pendaftaran/kunjungan/{$this->kunjungan->id}/panggil")->assertForbidden();
    $this->postJson("/antrean/{$this->kunjungan->id}/panggil")->assertForbidden();
});

test('layar puskesmas lain tidak menampilkan panggilan maupun nama pasien', function () {
    $this->postJson("/pendaftaran/kunjungan/{$this->kunjungan->id}/panggil")->assertOk();
    User::factory()->create()->puskesmas->forceFill(['layar_token' => 'token-lain'])->save();
    auth()->logout();
    Context::forget('puskesmas_id');

    $this->getJson('/layar/token-lain/data')->assertOk()
        ->assertJsonPath('dipanggil', null)->assertJsonPath('panggilan', [])->assertDontSee('Budi');
});

test('panggil asesmen ikut tampil di layar ruang tunggu', function () {
    $this->kunjungan->update(['tahap' => TahapKunjungan::Terdaftar]);
    $this->loket->puskesmas->forceFill(['layar_token' => 'token-uji'])->save();
    $perawat = User::factory()->create(['peran' => Peran::Perawat, 'puskesmas_id' => $this->loket->puskesmas_id]);

    $this->actingAs($perawat)->post("/antrean/{$this->kunjungan->id}/tahap", ['tahap' => 'asesmen'])->assertSessionHas('status');

    $this->getJson('/layar/token-uji/data')->assertJsonPath('panggilan.0.nomor', 'A-007');
});

test('layar tidak menampilkan kartu poli sehat, tetapi panggilannya tetap muncul', function () {
    $sehat = Poli::create(['nama' => 'Imunisasi', 'awalan' => 'I', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sehat']);
    $this->loket->puskesmas->forceFill(['layar_token' => 'token-uji'])->save();

    $this->getJson('/layar/token-uji/data')->assertJsonCount(1, 'poli')->assertJsonPath('poli.0.nama', 'Poli Umum');

    $this->kunjungan->update(['poli_id' => $sehat->id]);
    $this->postJson("/pendaftaran/kunjungan/{$this->kunjungan->id}/panggil")->assertOk();
    $this->getJson('/layar/token-uji/data')->assertJsonPath('dipanggil.poli', 'Imunisasi');
});

test('kunjungan tanggal lain yang baru dipanggil tetap muncul di layar', function () {
    $this->loket->puskesmas->forceFill(['layar_token' => 'token-uji'])->save();
    $this->kunjungan->update(['tanggal' => now()->subDays(13)->toDateString()]);

    $this->postJson("/pendaftaran/kunjungan/{$this->kunjungan->id}/panggil")->assertOk();

    $this->getJson('/layar/token-uji/data')->assertJsonPath('dipanggil.nomor', 'A-007')->assertJsonPath('panggilan.0.nomor', 'A-007');
});

test('panggilan menyiarkan sinyal tanpa data pasien ke saluran puskesmasnya', function () {
    Event::fake([PanggilanAntrean::class]);
    $this->loket->puskesmas->forceFill(['layar_token' => 'token-uji'])->save();

    $this->postJson("/pendaftaran/kunjungan/{$this->kunjungan->id}/panggil")->assertOk();

    Event::assertDispatched(PanggilanAntrean::class, fn (PanggilanAntrean $e) => $e->broadcastOn()->name === PanggilanAntrean::saluran('token-uji') && $e->broadcastWith() === []);
});

test('panggilan tetap berhasil walau Reverb tidak bisa dihubungi', function () {
    config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's',
        'broadcasting.connections.reverb.app_id' => '1', 'broadcasting.connections.reverb.options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false]]);
    Exceptions::fake();
    $this->loket->puskesmas->forceFill(['layar_token' => 'token-uji'])->save();

    $this->postJson("/pendaftaran/kunjungan/{$this->kunjungan->id}/panggil")->assertOk();
    Exceptions::assertReported(BroadcastException::class);
});

test('pengaturan suara panggilan berlaku di layar dan komputer pemanggil', function (string $pilihan, bool $layar, bool $petugas) {
    $this->loket->puskesmas->forceFill(['layar_token' => 'token-uji'])->save();

    $this->put('/modul/display/suara', ['suara_panggilan' => $pilihan])->assertRedirect('/modul/display');

    $this->getJson('/layar/token-uji/data')->assertJsonPath('suara', $layar);
    $this->actingAs($this->loket->fresh())->get('/modul/pendaftaran?tab=3')->assertSee('kunjunganDaftar('.($petugas ? 'true' : 'false').')', false);
})->with([['layar', true, false], ['petugas', false, true], ['keduanya', true, true]]);

test('pilihan suara tidak dikenal ditolak dan hanya mengubah puskesmas sendiri', function () {
    $lain = User::factory()->create()->puskesmas;

    $this->put('/modul/display/suara', ['suara_panggilan' => 'semua'])->assertSessionHasErrors('suara_panggilan');
    $this->put('/modul/display/suara', ['suara_panggilan' => 'layar']);

    expect($lain->fresh()->suara_panggilan)->toBe('keduanya')->and($this->loket->puskesmas->fresh()->suara_panggilan)->toBe('layar');
});
