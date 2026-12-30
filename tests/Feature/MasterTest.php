<?php

use App\Enums\Peran;
use App\Models\AuditLog;
use App\Models\Gudang;
use App\Models\Integrasi;
use App\Models\Nakes;
use App\Models\Poli;
use App\Models\Tarif;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    $this->admin = User::factory()->create(['peran' => Peran::Admin]);
    $this->actingAs($this->admin)->withSession(['masuk_pada' => now()->timestamp]);
    Context::add('puskesmas_id', $this->admin->puskesmas_id);
});

function poli(array $isi = []): Poli
{
    return Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan', ...$isi]);
}

function diPuskesmasLain(Closure $buat): mixed
{
    $asal = Context::get('puskesmas_id');
    Context::add('puskesmas_id', User::factory()->create()->puskesmas_id);
    $hasil = $buat();
    Context::add('puskesmas_id', $asal);

    return $hasil;
}

test('semua halaman konfigurasi bisa dibuka', function () {
    foreach (['modul/konfigurasi', 'konfigurasi/pengguna', 'konfigurasi/pengguna?arsip=1&urut=login&arah=desc&tab=admin'] as $url) {
        $this->get("/$url")->assertOk();
    }
    foreach (['farmasi/master-gudang', 'konfigurasi/poli', 'konfigurasi/nakes', 'konfigurasi/tarif', 'farmasi/data-obat'] as $jalur) {
        $this->get("/$jalur")->assertOk();
        $this->get("/$jalur?arsip=1&ukuran=5&urut=_status&arah=desc&q=a")->assertOk();
    }
});

test('peran selain admin ditolak', function () {
    $loket = User::factory()->create(['peran' => Peran::Loket]);
    $this->actingAs($loket);

    $this->get('/konfigurasi/poli')->assertForbidden();
    $this->post('/farmasi/master-gudang', ['kode' => 'G1', 'nama' => 'X'])->assertForbidden();
});

test('tambah, ubah, dan tercatat di audit', function () {
    $this->post('/konfigurasi/poli', ['nama' => 'Poli Gigi', 'awalan' => 'g', 'jenis' => 'Pelayanan'])->assertRedirect('/konfigurasi/poli');
    $poli = Poli::firstWhere('nama', 'Poli Gigi');
    expect($poli->awalan)->toBe('G');

    $this->put("/konfigurasi/poli/{$poli->id}", ['nama' => 'Poli Gigi Anak', 'awalan' => 'G', 'jenis' => 'Pelayanan'])->assertSessionHasNoErrors();
    $this->get('/konfigurasi/poli?urut=nama')->assertOk()->assertSee('Poli Gigi Anak');
    $this->assertDatabaseHas('audit_log', ['aksi' => 'ubah', 'entitas_id' => $poli->id]);
});

test('kode unik hanya di antara data aktif dalam satu puskesmas', function () {
    diPuskesmasLain(fn () => Gudang::create(['kode' => 'G1', 'nama' => 'Milik lain']));
    $data = ['kode' => 'G1', 'nama' => 'Gudang'];

    $this->post('/farmasi/master-gudang', $data)->assertSessionHasNoErrors();
    $this->post('/farmasi/master-gudang', ['nama' => 'Lain'] + $data)->assertSessionHasErrors('kode');

    $lama = Gudang::firstOrFail();
    $this->post("/farmasi/master-gudang/{$lama->id}/arsip");
    $this->post('/farmasi/master-gudang', $data)->assertSessionHasNoErrors();
    $this->post("/farmasi/master-gudang/{$lama->id}/arsip")->assertSessionHas('galat');
});

test('data terpakai diarsipkan, bukan dihapus', function () {
    $gudang = Gudang::create(['kode' => 'G1', 'nama' => 'Gudang']);
    poli(['gudang_id' => $gudang->id]);

    $this->delete("/farmasi/master-gudang/{$gudang->id}")->assertRedirect();
    expect($gudang->fresh()->arsip)->toBeTrue();

    $bebas = Gudang::create(['kode' => 'G2', 'nama' => 'Bebas']);
    $this->delete("/farmasi/master-gudang/{$bebas->id}");
    expect(Gudang::find($bebas->id))->toBeNull();
});

test('data puskesmas lain tidak bisa dibuka atau dirujuk', function () {
    $lain = diPuskesmasLain(fn () => Gudang::create(['kode' => 'GX', 'nama' => 'RahasiaLain']));

    $this->get('/farmasi/master-gudang')->assertDontSee('RahasiaLain');
    $this->put("/farmasi/master-gudang/{$lain->id}", ['kode' => 'Z', 'nama' => 'Z'])->assertNotFound();
    $this->post('/farmasi/master-gudang/hapus', ['ids' => [$lain->id]]);
    $this->assertDatabaseHas('gudang', ['id' => $lain->id, 'arsip' => false]);
    $this->delete("/farmasi/master-gudang/{$lain->id}")->assertNotFound();
    $this->post('/konfigurasi/poli', ['nama' => 'P', 'awalan' => 'P', 'jenis' => 'Pelayanan', 'gudang_id' => $lain->id])
        ->assertSessionHasErrors('gudang_id');
});

test('jadwal nakes tersimpan dan menolak tumpang tindih', function () {
    $poli = poli();
    $nakes = Nakes::create(['nama' => 'dr. A', 'profesi' => 'Dokter Umum', 'str' => 'S1', 'str_exp' => '2030-01-01']);
    $url = "/konfigurasi/nakes/{$nakes->id}/jadwal";
    $sesi = ['poli_id' => $poli->id, 'hari' => 1, 'mulai' => '08:00', 'selesai' => '12:00', 'kuota' => 20];

    $this->put($url, ['jadwal' => [$sesi]])->assertSessionHasNoErrors();
    $this->put($url, ['jadwal' => [$sesi, ['mulai' => '11:00', 'selesai' => '13:00'] + $sesi]])->assertSessionHasErrors('jadwal');
    expect($nakes->jadwal()->count())->toBe(1);
    $this->putJson($url, ['jadwal' => [$sesi, ['hari' => 2] + $sesi]])->assertOk()->assertJsonCount(2, 'jadwal');
    $this->putJson($url, ['jadwal' => [['mulai' => '12:00', 'selesai' => '08:00'] + $sesi]])->assertUnprocessable()->assertJsonValidationErrors('jadwal.0.selesai');
    $this->get($url)->assertOk();
    $this->get('/konfigurasi/nakes')->assertOk()->assertSee('dr. A');
});

test('pengguna: buat akun, lindungi admin terakhir, dan isolasi', function () {
    $this->post('/konfigurasi/pengguna', ['nama' => 'Budi', 'username' => 'budi', 'email' => 'Budi@x.test', 'peran' => 'loket'])
        ->assertSessionHas('status');
    $this->assertDatabaseHas('users', ['email' => 'budi@x.test', 'puskesmas_id' => $this->admin->puskesmas_id]);

    $this->post("/konfigurasi/pengguna/{$this->admin->id}/status")->assertSessionHas('galat');
    $this->put("/konfigurasi/pengguna/{$this->admin->id}", ['nama' => 'A', 'username' => 'adm', 'email' => 'a@x.test', 'peran' => 'loket'])
        ->assertSessionHas('galat');
    expect($this->admin->fresh()->aktif)->toBeTrue();

    $lain = User::factory()->create();
    $this->post("/konfigurasi/pengguna/{$lain->id}/password")->assertNotFound();
    $this->get('/konfigurasi/pengguna')->assertDontSee($lain->email);
});

test('profil puskesmas tersimpan', function () {
    $this->put('/konfigurasi/puskesmas', ['nama' => 'Puskesmas Baru', 'zona_waktu' => 'Asia/Makassar'])->assertSessionHasNoErrors();
    $this->put('/konfigurasi/puskesmas', ['nama' => 'X', 'zona_waktu' => 'Asia/Jakarta', 'wilayah_kode' => 'salah'])
        ->assertSessionHasErrors('wilayah_kode');

    expect($this->admin->puskesmas->fresh()->nama)->toBe('Puskesmas Baru');
});

test('semua daftar master tampil dengan data, termasuk urut tiap kolom', function () {
    $this->seed(DatabaseSeeder::class);
    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    Nakes::create(['nama' => 'dr. B', 'profesi' => 'Bidan', 'str' => 'S9', 'str_exp' => '2030-01-01', 'poli_id' => poli()->id]);
    Tarif::create(['kode' => 'T1', 'nama' => 'Jahit', 'kategori' => 'Tindakan', 'tarif' => 25000]);

    $this->get('/konfigurasi/nakes?urut=nik')->assertOk()->assertSee('dr. B');
    $this->get('/konfigurasi/tarif?urut=tarif')->assertOk()->assertSee('Rp 25.000');
});

test('tarif mempertahankan rincian jasa bila totalnya tidak berubah', function () {
    $tarif = Tarif::create(['kode' => 'T1', 'nama' => 'Daftar', 'kategori' => 'Pendaftaran', 'sarana' => 6000, 'pelayanan' => 4000]);
    $data = ['kode' => 'T1', 'nama' => 'Daftar', 'kategori' => 'Pendaftaran'];

    $this->put("/konfigurasi/tarif/{$tarif->id}", $data + ['tarif' => 10000])->assertSessionHasNoErrors();
    expect($tarif->fresh()->only('sarana', 'pelayanan'))->toEqual(['sarana' => 6000, 'pelayanan' => 4000]);
    $this->put("/konfigurasi/tarif/{$tarif->id}", $data + ['tarif' => 12000]);
    expect($tarif->fresh()->only('sarana', 'pelayanan'))->toEqual(['sarana' => 12000, 'pelayanan' => 0]);
});

test('logo hanya menerima gambar', function () {
    Storage::fake('local');
    $data = ['nama' => 'P', 'zona_waktu' => 'Asia/Jakarta'];

    $this->put('/konfigurasi/puskesmas', $data + ['logo' => UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')])->assertSessionHasErrors('logo');
    $this->put('/konfigurasi/puskesmas', $data + ['logo' => UploadedFile::fake()->image('x.png')])->assertSessionHasNoErrors();
    $this->get('/konfigurasi/logo')->assertOk();
});

test('audit trail menampilkan data terhapus per jenis dan bisa memulihkannya', function () {
    $gudang = Gudang::create(['kode' => 'GD9', 'nama' => 'Gudang Lama', 'arsip' => true]);

    $this->get('/audit-trail?jenis=gudang')->assertOk()->assertSee('Gudang Lama')->assertSee('Pulihkan');
    $this->get('/audit-trail?jenis=gudang&q=tidakada')->assertOk()->assertDontSee('Gudang Lama');
    $this->get('/audit-trail?jenis=ngawur')->assertOk();

    $this->from('/audit-trail?jenis=gudang')->post("/farmasi/master-gudang/{$gudang->id}/arsip")->assertRedirect('/audit-trail?jenis=gudang');
    expect($gudang->fresh()->arsip)->toBeFalse();
    $this->get('/audit-trail?jenis=gudang')->assertDontSee('Gudang Lama');
});

test('menu Lain-lain memuat Log Aktivitas dan Audit Trail, dan Audit Trail tidak menampilkan data puskesmas lain', function () {
    Gudang::create(['kode' => 'GD9', 'nama' => 'Gudang Lama', 'arsip' => true]);

    $this->get('/log')->assertOk()->assertSee('Lain-lain')->assertSee('Audit Trail');
    $this->actingAs(User::factory()->create(['peran' => Peran::Admin]));
    $this->get('/audit-trail?jenis=gudang')->assertOk()->assertDontSee('Gudang Lama');
});

test('No. STR dan masa berlakunya opsional pada nakes', function () {
    $this->post('/konfigurasi/nakes', ['nama' => 'dr. Tanpa STR', 'profesi' => 'Dokter Umum', 'str' => '', 'str_exp' => ''])->assertSessionHasNoErrors();
    $n = Nakes::where('nama', 'dr. Tanpa STR')->firstOrFail();
    expect($n->str)->toBeNull()->and($n->str_exp)->toBeNull();

    $this->post('/konfigurasi/nakes', ['nama' => 'dr. Tanpa STR 2', 'profesi' => 'Dokter Umum'])->assertSessionHasNoErrors();
    $this->put("/konfigurasi/nakes/{$n->id}", ['nama' => 'dr. Tanpa STR', 'profesi' => 'Dokter Umum', 'str' => 'S-1', 'str_exp' => 'bukan-tanggal'])->assertSessionHasErrors('str_exp');
    $this->get("/konfigurasi/nakes/{$n->id}/jadwal")->assertOk();
});

test('pengguna mengubah email dan password sendiri dengan konfirmasi password saat ini', function () {
    $this->admin->update(['password' => 'rahasia-lama']);
    $lain = User::factory()->create(['email' => 'dipakai@simpus.test']);
    $ubah = fn (array $isi) => $this->put('/profil', ['email' => $this->admin->email, 'password_lama' => 'rahasia-lama', ...$isi]);

    $this->get('/profil')->assertOk()->assertSee($this->admin->email)->assertSee('Profil Saya');
    $ubah(['password_lama' => 'salah'])->assertSessionHasErrors('password_lama');
    $ubah(['email' => 'dipakai@simpus.test'])->assertSessionHasErrors('email');
    $ubah(['password' => 'pendek', 'password_confirmation' => 'pendek'])->assertSessionHasErrors('password');
    $ubah(['password' => 'password-baru-1', 'password_confirmation' => 'beda'])->assertSessionHasErrors('password');
    expect(Hash::check('rahasia-lama', $this->admin->fresh()->password))->toBeTrue();

    $ubah(['email' => 'Baru@Simpus.Test', 'password' => 'password-baru-1', 'password_confirmation' => 'password-baru-1'])->assertSessionHasNoErrors()->assertSessionHas('status', 'Email dan password diperbarui.');
    expect($this->admin->fresh()->email)->toBe('baru@simpus.test')->and(Hash::check('password-baru-1', $this->admin->fresh()->password))->toBeTrue();
    expect(AuditLog::all()->toJson())->not->toContain('password-baru-1')->not->toContain('rahasia-lama');
    expect($lain->fresh()->email)->toBe('dipakai@simpus.test');
});

test('profil hanya mengubah akun yang sedang masuk', function () {
    $lain = User::factory()->create(['password' => 'milik-orang']);

    $this->put('/profil', ['email' => 'x@simpus.test', 'password_lama' => 'milik-orang'])->assertSessionHasErrors('password_lama');
    expect($lain->fresh()->email)->not->toBe('x@simpus.test');
    auth()->logout();
    $this->get('/profil')->assertRedirect('/login');
});

test('menu Farmasi memuat enam halaman dan hanya untuk peran farmasi', function () {
    $this->get('/modul/farmasi')->assertOk()->assertSee('Resep Masuk');
    foreach (['resep-masuk' => 'Resep Masuk', 'data-obat' => 'Data Obat', 'master-gudang' => 'Master Gudang', 'distribusi-barang' => 'Distribusi Barang', 'stock-opname' => 'Stock Opname', 'penerimaan-barang' => 'Penerimaan Barang'] as $jalur => $label) {
        $this->get("/farmasi/{$jalur}")->assertOk()->assertSee($label)->assertSee('Penerimaan Barang');
    }

    $this->actingAs(User::factory()->create(['peran' => Peran::Kasir, 'puskesmas_id' => $this->admin->puskesmas_id]));
    $this->get('/farmasi/resep-masuk')->assertForbidden();
    $this->actingAs(User::factory()->create(['peran' => Peran::Apotek, 'puskesmas_id' => $this->admin->puskesmas_id]));
    $this->get('/farmasi/stock-opname')->assertOk();
});

test('Export Excel tersedia di Master Nakes dan Master Tindakan, tidak di Master Poli', function () {
    $this->post('/konfigurasi/nakes', ['nama' => 'dr. Ekspor', 'profesi' => 'Dokter Umum'])->assertSessionHasNoErrors();

    $this->get('/konfigurasi/nakes')->assertOk()->assertSee('Export Excel');
    $this->get('/konfigurasi/tarif')->assertOk()->assertSee('Export Excel');
    $this->get('/konfigurasi/poli')->assertOk()->assertDontSee('Export Excel');

    $r = $this->get('/konfigurasi/nakes/ekspor?q=Ekspor');
    $r->assertOk()->assertDownload();
    ob_start();
    $r->baseResponse->sendContent();
    $isi = ob_get_clean();
    expect(strlen($isi))->toBeGreaterThan(500)->and(substr($isi, 0, 2))->toBe('PK');

    $this->get('/konfigurasi/poli/ekspor')->assertNotFound();
});

test('akun i-Care nakes tersimpan terenkripsi, tidak pernah dikirim balik, dan kosong berarti tidak diubah', function () {
    $data = ['nama' => 'dr. Icare', 'profesi' => 'Dokter Umum', 'icare_username' => 'dokter-icare', 'icare_password' => 'Rahasia#123'];
    $this->post('/konfigurasi/nakes', $data)->assertSessionHasNoErrors();
    $nakes = Nakes::where('nama', 'dr. Icare')->firstOrFail();

    expect($nakes->icare_password)->toBe('Rahasia#123')
        ->and(DB::table('nakes')->where('id', $nakes->id)->value('icare_password'))->not->toContain('Rahasia');
    $this->get('/konfigurasi/nakes')->assertOk()->assertSee('Password i-Care')->assertDontSee('Poli Tugas')->assertDontSee('Rahasia#123');

    $this->put("/konfigurasi/nakes/{$nakes->id}", [...$data, 'icare_password' => ''])->assertSessionHasNoErrors();
    expect($nakes->fresh()->icare_password)->toBe('Rahasia#123');

    $this->put("/konfigurasi/nakes/{$nakes->id}", [...$data, 'icare_password' => Integrasi::MASK])->assertSessionHasNoErrors();
    expect($nakes->fresh()->icare_password)->toBe('Rahasia#123');

    $this->postJson("/konfigurasi/nakes/{$nakes->id}/sandi")->assertOk()->assertExactJson(['nilai' => 'Rahasia#123']);
    expect(AuditLog::where('aksi', 'lihat')->where('entitas', 'Tenaga Kesehatan')->count())->toBe(1);
    $lain = User::factory()->create(['peran' => auth()->user()->peran]);
    $saya = auth()->user();
    $this->actingAs($lain)->postJson("/konfigurasi/nakes/{$nakes->id}/sandi")->assertNotFound();
    $this->actingAs($saya);
    Context::add('puskesmas_id', $saya->puskesmas_id);

    $this->put("/konfigurasi/nakes/{$nakes->id}", [...$data, 'icare_username' => ''])->assertSessionHasNoErrors();
    expect($nakes->fresh()->icare_password)->toBeNull();
});

test('tanggal SIP opsional dan tanggal berakhir tidak boleh sebelum mulai', function () {
    $data = ['nama' => 'dr. SIP', 'profesi' => 'Dokter Umum'];

    $this->post('/konfigurasi/nakes', [...$data, 'sip_mulai' => '2027-01-01', 'sip_akhir' => '2026-01-01'])->assertSessionHasErrors('sip_akhir');
    $this->post('/konfigurasi/nakes', [...$data, 'sip_akhir' => '2031-01-01'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('nakes', ['nama' => 'dr. SIP', 'sip_mulai' => null, 'sip_akhir' => '2031-01-01']);
});

test('email dan password di data nakes membuat akun login yang mengikuti status nakes', function () {
    $data = ['nama' => 'Bd. Login', 'profesi' => 'Bidan', 'email' => 'Bidan.Login@simpus.test', 'password' => 'sandi-awal'];

    $this->post('/konfigurasi/nakes', [...$data, 'password' => ''])->assertSessionHasErrors('password');
    $this->post('/konfigurasi/nakes', [...$data, 'email' => auth()->user()->email])->assertSessionHasErrors('email');
    $this->post('/konfigurasi/nakes', $data)->assertSessionHasNoErrors();

    $nakes = Nakes::where('nama', 'Bd. Login')->firstOrFail();
    $akun = $nakes->user;
    expect($akun->email)->toBe('bidan.login@simpus.test')
        ->and($akun->peran)->toBe(Peran::Perawat)
        ->and($akun->puskesmas_id)->toBe(auth()->user()->puskesmas_id)
        ->and(Hash::check('sandi-awal', $akun->password))->toBeTrue();
    $this->get('/konfigurasi/nakes')->assertOk()->assertSee('bidan.login@simpus.test', false)->assertDontSee('sandi-awal');
    $this->get('/konfigurasi/nakes/ekspor')->assertOk()->streamedContent();

    $this->put("/konfigurasi/nakes/{$nakes->id}", [...$data, 'password' => ''])->assertSessionHasNoErrors();
    expect(Hash::check('sandi-awal', $akun->fresh()->password))->toBeTrue();

    $this->post("/konfigurasi/nakes/{$nakes->id}/arsip");
    expect($akun->fresh()->aktif)->toBeFalse();
});
