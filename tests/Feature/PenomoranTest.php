<?php

use App\Models\Pasien;
use App\Models\Registrasi;
use App\Models\User;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->puskesmas = User::factory()->create()->puskesmas;
    Context::add('puskesmas_id', $this->puskesmas->id);
});

test('nomor registrasi: awalan menurut poli, lalu yymmdd dan 4 angka urut per hari', function () {
    expect(Registrasi::nomorBaru('2026-12-30', ['Poli Umum']))->toBe('RJ2612300001')
        ->and(Registrasi::nomorBaru('2026-12-30', ['Poli Gigi']))->toBe('RJ2612300002')
        ->and(Registrasi::nomorBaru('2026-12-30', ['UGD']))->toBe('IG2612300001')
        ->and(Registrasi::nomorBaru('2026-12-30', ['Rawat Inap']))->toBe('RI2612300001')
        ->and(Registrasi::nomorBaru('2026-12-31', ['Poli Umum']))->toBe('RJ2612310001');
});

test('rapikan nomor: simulasi tidak mengubah apa pun, --terapkan hanya mengubah puskesmas yang disebut', function () {
    Storage::fake('local');
    $buat = function (string $puskesmasId): array {
        Context::add('puskesmas_id', $puskesmasId);
        $pasien = Pasien::create(['no_rm' => 'RM-000007', 'nama' => 'Budi', 'jk' => 'L', 'tgl_lahir' => '1990-01-01', 'jaminan' => 'Umum']);
        $reg = Registrasi::create(['pasien_id' => $pasien->id, 'tanggal' => '2026-12-30', 'no_registrasi' => 'REG-20261230-001', 'jaminan' => 'Umum', 'pj_nama' => 'Budi', 'pj_hubungan' => 'Pasien Sendiri']);

        return [$pasien, $reg];
    };
    [$pasien, $reg] = $buat($this->puskesmas->id);
    $lain = User::factory()->create()->puskesmas;
    [$pasienLain, $regLain] = $buat($lain->id);

    $this->artisan('simpus:rapikan-nomor', ['puskesmas' => $this->puskesmas->nama])->assertSuccessful();
    expect($pasien->fresh()->no_rm)->toBe('RM-000007');

    $this->artisan('simpus:rapikan-nomor', ['puskesmas' => $this->puskesmas->nama, '--terapkan' => true])->assertSuccessful();
    Context::add('puskesmas_id', $this->puskesmas->id);
    expect($pasien->fresh()->no_rm)->toBe('000007')->and($reg->fresh()->no_registrasi)->toBe('RJ2612300001');
    Context::add('puskesmas_id', $lain->id);
    expect($pasienLain->fresh()->no_rm)->toBe('RM-000007')->and($regLain->fresh()->no_registrasi)->toBe('REG-20261230-001');
});
