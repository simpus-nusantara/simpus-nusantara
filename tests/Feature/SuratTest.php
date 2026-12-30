<?php

use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Models\Kunjungan;
use App\Models\Nakes;
use App\Models\Pasien;
use App\Models\Poli;
use App\Models\Registrasi;
use App\Models\Surat;
use App\Models\User;
use Illuminate\Support\Facades\Context;

beforeEach(function () {
    $this->withoutVite();
    $this->dokter = User::factory()->create(['peran' => Peran::Dokter]);
    $this->actingAs($this->dokter)->withSession(['masuk_pada' => now()->timestamp]);
    Context::add('puskesmas_id', $this->dokter->puskesmas_id);
    $poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan']);
    $pasien = Pasien::create(['no_rm' => '000001', 'nama' => 'Siti Aminah', 'jk' => 'P', 'tgl_lahir' => '1990-01-01', 'jaminan' => 'Umum']);
    $reg = Registrasi::create(['pasien_id' => $pasien->id, 'tanggal' => today()->toDateString(), 'no_registrasi' => 'RJ-1', 'jaminan' => 'Umum', 'pj_nama' => 'Siti', 'pj_hubungan' => 'Pasien Sendiri']);
    $this->kunjungan = Kunjungan::create(['registrasi_id' => $reg->id, 'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'tanggal' => today()->toDateString(), 'no_antrean' => 'A-001',
        'jaminan' => 'Umum', 'tahap' => TahapKunjungan::Menunggu, 'pj_nama' => 'Siti', 'pj_hubungan' => 'Pasien Sendiri']);
    $this->nakes = Nakes::create(['nama' => 'dr. Andi', 'profesi' => 'Dokter Umum', 'sip' => 'SIP-9']);
    $this->url = "/pemeriksaan/{$this->kunjungan->id}/surat";
});

test('surat ditambah ke daftar, dicetak, diubah tanpa nomor baru, dan dihapus tanpa hilang permanen', function () {
    $this->get("/pemeriksaan/{$this->kunjungan->id}")->assertOk()->assertSee('Tambah Surat');
    $data = ['jenis' => 'sakit', 'nakes_id' => $this->nakes->id, 'mulai' => '2026-03-01', 'hari' => 3];

    $baris = $this->postJson($this->url, $data)->assertCreated()->assertJsonPath('ringkas', 'Istirahat 3 hari mulai 01-03-2026')->json();
    expect($baris['nomor'])->toStartWith('001/SKS/');
    $this->get($baris['cetak'])->assertOk()->assertSee('Siti Aminah')->assertSee('03 Maret 2026')->assertSee('dr. Andi')->assertSee('SIP-9');

    $this->putJson($baris['url'], [...$data, 'hari' => 5])->assertOk()->assertJsonPath('nomor', $baris['nomor']);
    expect(Surat::sole())->isi->toMatchArray(['hari' => 5]);
    $this->postJson($this->url, $data)->assertCreated()->assertJsonFragment(['jenis' => 'sakit']);
    expect(Surat::count())->toBe(2);

    $this->deleteJson($baris['url'])->assertOk();
    expect(Surat::count())->toBe(1)->and(Surat::withTrashed()->count())->toBe(2);
    $this->get($baris['cetak'])->assertNotFound();
});

test('surat sehat memeriksa isian dan tertutup bagi puskesmas lain', function () {
    $data = ['jenis' => 'sehat', 'nakes_id' => $this->nakes->id, 'keperluan' => 'Melamar kerja', 'hasil' => 'Sehat', 'tekanan_darah' => '120/80'];

    $this->postJson($this->url, [...$data, 'keperluan' => ''])->assertJsonValidationErrors('keperluan');
    $baris = $this->postJson($this->url, $data)->assertCreated()->json();
    $this->get($baris['cetak'])->assertSee('Melamar kerja')->assertSee('120/80 mmHg');

    $this->actingAs(User::factory()->create(['peran' => Peran::Dokter]));
    $this->get($baris['cetak'])->assertNotFound();
    $this->deleteJson($baris['url'])->assertNotFound();
    $this->postJson($this->url, $data)->assertJsonValidationErrors('nakes_id');
});
