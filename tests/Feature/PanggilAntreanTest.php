<?php

use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Poli;
use App\Models\Registrasi;
use App\Models\User;
use Illuminate\Support\Facades\Context;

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

    $this->get("/layar/{$token}/data")->assertOk()->assertJsonPath('dipanggil.nomor', 'A-007')->assertJsonPath('dipanggil.poli', 'Poli Umum')->assertJsonStructure(['dipanggil' => ['waktu']]);

    // Panggilan lebih dari 90 detik lalu tidak lagi ditampilkan (kecuali berstatus dipanggil).
    $this->kunjungan->update(['dipanggil_at' => now()->subMinutes(5)]);
    $this->get("/layar/{$token}/data")->assertJsonPath('dipanggil', null);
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
