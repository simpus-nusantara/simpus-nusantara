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
    $this->puskesmas = User::factory()->create(['peran' => Peran::Loket])->puskesmas;
    $this->puskesmas->forceFill(['anjungan_token' => 'token-anjungan'])->save();
    Context::add('puskesmas_id', $this->puskesmas->id);
    $this->hari = now($this->puskesmas->zona_waktu)->toDateString();
    $this->poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sakit']);
    $this->pasien = Pasien::create(['no_rm' => 'RM-0001', 'nik' => '3201010101900001', 'no_bpjs' => '0001234567890', 'nama' => 'Budi Santoso', 'jk' => 'L', 'tgl_lahir' => '1990-05-10', 'jaminan' => 'Umum']);
    $this->url = '/anjungan/token-anjungan';
});

function kunjunganAnjungan(): Kunjungan
{
    return Kunjungan::withoutGlobalScopes()->firstOrFail();
}

test('NIK atau nomor BPJS membuka pilihan poli dengan nama pasien', function (string $nomor) {
    $this->get($this->url)->assertOk()->assertSee('Masukkan NIK');
    $this->post($this->url, ['nomor' => $nomor])->assertRedirect("{$this->url}/pilih");
    $this->get("{$this->url}/pilih")->assertOk()->assertSee('Budi Santoso')->assertSee('Poli Umum')->assertDontSee('Keluhan');
})->with(['3201010101900001', '0001234567890']);

test('nomor salah atau tidak terdaftar ditolak', function () {
    $this->post($this->url, ['nomor' => '123'])->assertSessionHasErrors('nomor');
    $this->post($this->url, ['nomor' => '3201010101900009'])->assertSessionHasErrors('nomor');
    $this->get("{$this->url}/pilih")->assertRedirect($this->url);
});

test('memilih poli membuat nomor antrean dan tiket dicetak', function () {
    $this->post($this->url, ['nomor' => '3201010101900001']);
    $this->post("{$this->url}/ambil", ['poli_id' => $this->poli->id, 'jaminan' => 'Umum'])
        ->assertRedirect("{$this->url}/tiket")->assertSessionHas('cetak');

    expect(kunjunganAnjungan())->no_antrean->toBe('A-001')->tahap->toBe(TahapKunjungan::Terdaftar);
    $this->get("{$this->url}/tiket")->assertOk()->assertSee('A-001')->assertSee('cetakOtomatis(true)', false)->assertSee('Budi Santoso');
    // Identitas sudah dilepas: tidak bisa mengambil nomor lagi tanpa memasukkan NIK.
    $this->post("{$this->url}/ambil", ['poli_id' => $this->poli->id, 'jaminan' => 'Umum'])->assertRedirect($this->url);
    expect(Kunjungan::withoutGlobalScopes()->count())->toBe(1);
});

test('poli yang sama tidak bisa diambil dua kali, dan poli di luar jadwal tertutup', function () {
    $this->post($this->url, ['nomor' => '3201010101900001']);
    $this->post("{$this->url}/ambil", ['poli_id' => $this->poli->id, 'jaminan' => 'Umum']);
    $this->post($this->url, ['nomor' => '3201010101900001']);
    $this->post("{$this->url}/ambil", ['poli_id' => $this->poli->id, 'jaminan' => 'Umum'])->assertSessionHasErrors('poli_id');
    expect(Kunjungan::withoutGlobalScopes()->count())->toBe(1);
    $this->get("{$this->url}/pilih")->assertSee('Nomor Anda: A-001');
    $this->post("{$this->url}/cetak-ulang")->assertRedirect("{$this->url}/tiket");
});

test('check-in antrean online mengubahnya menjadi terdaftar', function () {
    $reg = Registrasi::create(['pasien_id' => $this->pasien->id, 'tanggal' => $this->hari, 'no_registrasi' => 'REG-1', 'jaminan' => 'BPJS', 'pj_nama' => 'Budi', 'pj_hubungan' => 'Pasien Sendiri']);
    Kunjungan::create(['registrasi_id' => $reg->id, 'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'tanggal' => $this->hari, 'no_antrean' => 'A-005',
        'jaminan' => 'BPJS', 'tahap' => TahapKunjungan::Online, 'pj_nama' => 'Budi', 'pj_hubungan' => 'Pasien Sendiri']);

    $this->post($this->url, ['nomor' => '0001234567890']);
    $this->get("{$this->url}/pilih")->assertSee('Check-in');
    $this->post("{$this->url}/checkin")->assertRedirect("{$this->url}/tiket");
    expect(kunjunganAnjungan()->tahap)->toBe(TahapKunjungan::Terdaftar);
});

test('anjungan terisolasi per puskesmas', function () {
    $lain = User::factory()->create()->puskesmas;
    $lain->forceFill(['anjungan_token' => 'token-lain'])->save();
    Context::add('puskesmas_id', $lain->id);
    $poliLain = Poli::create(['nama' => 'Poli Lain', 'awalan' => 'Z', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sakit']);

    // Pasien puskesmas pertama tidak ditemukan di anjungan puskesmas lain.
    $this->post('/anjungan/token-lain', ['nomor' => '3201010101900001'])->assertSessionHasErrors('nomor');
    // Poli puskesmas lain tidak bisa dipilih, dan sesi tidak berlaku lintas tautan.
    $this->post($this->url, ['nomor' => '3201010101900001']);
    $this->get('/anjungan/token-lain/pilih')->assertRedirect('/anjungan/token-lain');
    $this->post("{$this->url}/ambil", ['poli_id' => $poliLain->id, 'jaminan' => 'Umum'])->assertSessionHasErrors('poli_id');
    $this->get('/anjungan/salah')->assertNotFound();
    expect(Kunjungan::withoutGlobalScopes()->count())->toBe(0);
});

test('petugas loket melihat dan mengganti tautan anjungan', function () {
    $loket = User::where('puskesmas_id', $this->puskesmas->id)->firstOrFail();
    $this->actingAs($loket)->withSession(['masuk_pada' => now()->timestamp])->get('/modul/display')->assertOk()->assertSee('/anjungan/token-anjungan');
    $this->post('/modul/display/anjungan')->assertRedirect('/modul/display');
    expect($this->puskesmas->fresh()->anjungan_token)->not->toBe('token-anjungan');
});

test('anjungan hanya menawarkan poli sakit', function () {
    $sehat = Poli::create(['nama' => 'Imunisasi', 'awalan' => 'I', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sehat']);
    $this->post($this->url, ['nomor' => '3201010101900001']);

    $this->get("{$this->url}/pilih")->assertSee('Poli Umum')->assertDontSee('Imunisasi');
    $this->post("{$this->url}/ambil", ['poli_id' => $sehat->id, 'jaminan' => 'Umum'])->assertSessionHasErrors('poli_id');
    expect(Kunjungan::withoutGlobalScopes()->count())->toBe(0);
});
