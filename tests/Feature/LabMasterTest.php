<?php

use App\Enums\Peran;
use App\Models\LabKatalog;
use App\Models\LabKatalogParameter;
use App\Models\LabTindakan;
use App\Models\User;
use Database\Seeders\LabKatalogSeeder;
use Illuminate\Support\Facades\Context;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(LabKatalogSeeder::class);
    $this->lab = User::factory()->create(['peran' => Peran::Lab]);
    $this->actingAs($this->lab)->withSession(['masuk_pada' => now()->timestamp]);
    Context::add('puskesmas_id', $this->lab->puskesmas_id);
});

test('seeder katalog aman dijalankan berulang dan tidak menyentuh pilihan puskesmas', function () {
    $jumlah = LabKatalog::count();
    $this->post('/lab/tindakan/gunakan', ['kode' => ['HEM-001']])->assertRedirect();
    $this->seed(LabKatalogSeeder::class);

    expect($jumlah)->toBeGreaterThan(40)->and(LabKatalog::count())->toBe($jumlah)
        ->and(LabKatalogParameter::where('katalog_kode', 'HEM-001')->count())->toBe(5)
        ->and(LabTindakan::count())->toBe(1);
});

test('halaman master lab dan katalog bisa dibuka', function () {
    $this->get('/lab/master')->assertOk()->assertSee('Tindakan Digunakan');
    $this->get('/lab/master?tab=katalog')->assertOk()->assertSee('Darah Rutin')->assertSee('Hematologi');
    // Satuan dan nilai normal tampil langsung di daftar katalog.
    $this->get('/lab/master?tab=katalog&kelompok=Hematologi')->assertSee('g/dL')->assertSee('L: 13,0–17,0; P: 12,0–15,0')->assertSee('Nilai Normal');
    // Alamat lama dialihkan ke halaman master.
    $this->get('/modul/lab?tab=katalog&q=urin')->assertRedirect('/lab/master?tab=katalog&q=urin');
    $this->get('/lab/master?tab=katalog&kelompok=Urinalisis&q=urin&ukuran=10')->assertOk()->assertSee('Urin Rutin')->assertDontSee('Darah Rutin');
});

test('puskesmas memilih tindakan dari katalog tanpa input ulang', function () {
    $this->post('/lab/tindakan/gunakan', ['kode' => ['HEM-001', 'KIM-001']])->assertRedirect('/lab/master?tab=digunakan')->assertSessionHas('status');

    $t = LabTindakan::firstWhere('kode', 'HEM-001');
    expect(LabTindakan::count())->toBe(2)
        ->and($t->nama)->toBe('Darah Rutin')->and($t->kelompok)->toBe('Hematologi')->and($t->katalog_kode)->toBe('HEM-001')->and($t->tarif)->toBe(0);

    // Yang sudah digunakan dilewati, bukan digandakan; tampil sebagai "Sudah digunakan".
    $this->post('/lab/tindakan/gunakan', ['kode' => ['HEM-001']])->assertSessionHas('status');
    expect(LabTindakan::count())->toBe(2);
    $this->get('/lab/master?tab=katalog')->assertSee('Sudah digunakan');
});

test('gunakan seluruh kelompok dan wajib memilih sesuatu', function () {
    $this->post('/lab/tindakan/gunakan', ['kelompok' => 'Urinalisis'])->assertSessionHas('status');
    expect(LabTindakan::pluck('kelompok')->unique()->all())->toBe(['Urinalisis'])->and(LabTindakan::count())->toBe(LabKatalog::where('kelompok', 'Urinalisis')->count());

    $this->post('/lab/tindakan/gunakan', [])->assertSessionHasErrors('kode');
    $this->post('/lab/tindakan/gunakan', ['kode' => ['TIDAK-ADA']])->assertSessionHasErrors('kode.0');
});

test('tindakan manual: kode unik, tarif, ubah, arsip, dan pulihkan', function () {
    $this->post('/lab/tindakan', ['kode' => 'MNL-1', 'nama' => 'Tes Khusus', 'kelompok' => 'Lain-lain', 'tarif' => 15000])->assertRedirect('/lab/master?tab=digunakan');
    $t = LabTindakan::firstWhere('kode', 'MNL-1');
    expect($t->katalog_kode)->toBeNull()->and($t->tarif)->toBe(15000);

    $this->post('/lab/tindakan', ['kode' => 'MNL-1', 'nama' => 'Ganda', 'kelompok' => 'X', 'tarif' => 0])->assertSessionHasErrors('kode');

    $this->put("/lab/tindakan/{$t->id}", ['kode' => 'MNL-1', 'nama' => 'Tes Khusus B', 'kelompok' => 'Lain-lain', 'tarif' => 20000])->assertSessionHas('status');
    expect($t->fresh()->nama)->toBe('Tes Khusus B')->and($t->fresh()->tarif)->toBe(20000);

    $this->post("/lab/tindakan/{$t->id}/arsip")->assertSessionHas('status');
    expect($t->fresh()->arsip)->toBeTrue();
    // Kode yang diarsipkan boleh dipakai lagi, dan arsip lama tidak bisa dipulihkan bila bentrok.
    $this->post('/lab/tindakan', ['kode' => 'MNL-1', 'nama' => 'Baru', 'kelompok' => 'X', 'tarif' => 0])->assertSessionHasNoErrors();
    $this->post("/lab/tindakan/{$t->id}/arsip")->assertSessionHas('galat');
});

test('tindakan dari katalog: kode tidak bisa diubah, tarif bisa; arsip lalu gunakan lagi memulihkan', function () {
    $this->post('/lab/tindakan/gunakan', ['kode' => ['KIM-002']]);
    $t = LabTindakan::firstWhere('kode', 'KIM-002');

    $this->put("/lab/tindakan/{$t->id}", ['kode' => 'LAIN', 'nama' => $t->nama, 'kelompok' => $t->kelompok, 'tarif' => 5000])->assertSessionHasErrors('kode');
    $this->put("/lab/tindakan/{$t->id}", ['nama' => $t->nama, 'kelompok' => $t->kelompok, 'tarif' => 5000])->assertSessionHasNoErrors();
    expect($t->fresh()->tarif)->toBe(5000);

    $this->post("/lab/tindakan/{$t->id}/arsip");
    $this->post('/lab/tindakan/gunakan', ['kode' => ['KIM-002']])->assertSessionHas('status');
    expect(LabTindakan::count())->toBe(1)->and($t->fresh()->arsip)->toBeFalse();
});

test('pilihan puskesmas terpisah per puskesmas dan hanya peran lab/admin yang boleh', function () {
    $this->post('/lab/tindakan/gunakan', ['kode' => ['HEM-001']]);
    $lain = User::factory()->create(['peran' => Peran::Lab]);
    $this->actingAs($lain);
    Context::add('puskesmas_id', $lain->puskesmas_id);

    expect(LabTindakan::count())->toBe(0);
    $this->post('/lab/tindakan/gunakan', ['kode' => ['HEM-001']])->assertSessionHasNoErrors();
    expect(LabTindakan::count())->toBe(1);

    $loket = User::factory()->create(['peran' => Peran::Loket]);
    $this->actingAs($loket);
    $this->get('/lab/master')->assertForbidden();
    $this->post('/lab/tindakan/gunakan', ['kode' => ['HEM-001']])->assertForbidden();
});
