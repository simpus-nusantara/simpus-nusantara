<?php

use App\Enums\Peran;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->admin = User::factory()->create(['peran' => Peran::Admin]);
    $this->actingAs($this->admin)->withSession(['masuk_pada' => now()->timestamp]);
});

test('kop surat tersimpan tanpa skrip maupun gambar dari luar', function () {
    $this->put('/konfigurasi/dokumen', ['kop_surat' => '<p style="text-align:center;position:fixed" onclick="x()"><strong>PUSKESMAS</strong></p>'
        .'<script>alert(1)</script><img src="https://jahat.example/a.png"><img src="/dokumen/kop/abc123.png">'])->assertSessionHasNoErrors();

    $kop = $this->admin->puskesmas->fresh()->kop_surat;
    expect($kop)->toContain('text-align:center', 'PUSKESMAS', '/dokumen/kop/abc123.png')
        ->not->toContain('script', 'onclick', 'position', 'jahat.example');
    $this->get('/konfigurasi/dokumen')->assertOk()->assertSee('Pengaturan Dokumen')->assertSee('<strong>PUSKESMAS</strong>', false);
});

test('HTML yang ditulis lewat tombol sumber dipertahankan', function () {
    $html = '<div style="display:flex;align-items:center"><table width="100%" border="0"><tbody><tr><td width="20%" valign="top">A</td></tr></tbody></table></div>';
    $this->put('/konfigurasi/dokumen', ['kop_surat' => $html])->assertSessionHasNoErrors();

    expect($this->admin->puskesmas->fresh()->kop_surat)->toBe($html);
});

test('gambar kop hanya terbaca oleh puskesmas pemiliknya, dan hanya Admin yang mengunggah', function () {
    $url = $this->postJson('/konfigurasi/dokumen/gambar', ['upload' => UploadedFile::fake()->image('kop.png')])->assertOk()->json('url');
    $this->get($url)->assertOk();
    $this->postJson('/konfigurasi/dokumen/gambar', ['upload' => UploadedFile::fake()->create('a.svg', 1, 'image/svg+xml')])->assertStatus(422);

    $this->actingAs(User::factory()->create(['peran' => Peran::Dokter]))->get($url)->assertNotFound();
    $dokter = User::factory()->create(['peran' => Peran::Dokter, 'puskesmas_id' => $this->admin->puskesmas_id]);
    $this->actingAs($dokter)->get($url)->assertOk();
    $this->get('/konfigurasi/dokumen')->assertForbidden();
});
