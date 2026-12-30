<?php

use App\Enums\Modul;
use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\Nakes;
use App\Models\Pasien;
use App\Models\Pemeriksaan;
use App\Models\Poli;
use App\Models\Registrasi;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->withoutVite());

function sebagai(Peran $peran): User
{
    $user = User::factory()->create(['peran' => $peran]);
    test()->actingAs($user)->withSession(['masuk_pada' => now()->timestamp]);

    return $user;
}

test('setiap peran hanya bisa membuka modulnya', function (Peran $peran) {
    sebagai($peran);

    foreach (Modul::cases() as $modul) {
        $url = $modul === Modul::Log ? '/log' : "/modul/{$modul->value}";
        // Farmasi dan kasir ikut melihat papan antrean (hanya untuk memanggil dan menindaklanjuti tugasnya).
        $lihatAntrean = $modul === Modul::Antrean && in_array($peran, [Peran::Apotek, Peran::Kasir], true);
        $this->get($url)->assertStatus($peran->boleh($modul) || $lihatAntrean ? 200 : 403);
    }
})->with(Peran::cases());

test('log hanya menampilkan data puskesmas sendiri', function () {
    $lain = User::factory()->create();
    AuditLog::catat('buat', 'RahasiaLain', user: $lain);
    $admin = sebagai(Peran::Admin);
    AuditLog::catat('buat', 'MilikSendiri', user: $admin);

    $this->get('/log')->assertOk()->assertSee('MilikSendiri')->assertDontSee('RahasiaLain');
    $this->get('/log?q=Rahasia')->assertDontSee('RahasiaLain</td>', false);
});

test('tanpa puskesmas aktif tidak ada baris yang keluar', function () {
    AuditLog::catat('buat', 'Apa', user: User::factory()->create());
    Context::forget('puskesmas_id');

    expect(AuditLog::count())->toBe(0);
});

test('puskesmas aktif menang atas puskesmas_id kiriman', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    Context::add('puskesmas_id', $a->puskesmas_id);
    AuditLog::create(['puskesmas_id' => $b->puskesmas_id, 'aksi' => 'buat', 'entitas' => 'X']);

    expect(DB::table('audit_log')->value('puskesmas_id'))->toBe($a->puskesmas_id);
});

test('audit log tidak bisa diubah atau dihapus', function () {
    AuditLog::catat('buat', 'X', user: User::factory()->create());

    expect(fn () => DB::table('audit_log')->update(['aksi' => 'ubah']))->toThrow(QueryException::class, 'tambah-saja')
        ->and(fn () => DB::table('audit_log')->delete())->toThrow(QueryException::class, 'tambah-saja');
});

test('footer bernama puskesmas tampil di halaman petugas, tidak di halaman publik', function () {
    $this->withoutVite();
    $user = User::factory()->create(['peran' => Peran::Admin]);
    $teks = "{$user->puskesmas->nama} - copyright kliksimpus nusantara";

    $this->get('/login')->assertDontSee('copyright kliksimpus');
    $this->actingAs($user)->withSession(['masuk_pada' => now()->timestamp]);
    $this->get('/modul/pendaftaran')->assertSee($teks);
    $this->get('/')->assertSee($teks);
});

test('papan antrean dokter hanya berisi tab belum selesai dan selesai pelayanan', function () {
    $dokter = User::factory()->create(['peran' => Peran::Dokter]);
    $this->actingAs($dokter)->withSession(['masuk_pada' => now()->timestamp]);

    $this->get('/modul/antrean')->assertOk()
        ->assertSeeInOrder(['Belum Selesai Pelayanan', 'Selesai Pelayanan'])
        ->assertDontSee('Pendaftaran Online')->assertDontSee('Asesmen Keperawatan');

    $perawat = User::factory()->create(['peran' => Peran::Perawat, 'puskesmas_id' => $dokter->puskesmas_id]);
    $this->actingAs($perawat)->get('/modul/antrean')->assertSee('Asesmen Keperawatan')->assertDontSee('Belum Selesai Pelayanan');
});

test('tombol papan antrean mengikuti peran, dan farmasi serta kasir hanya bisa melihat', function () {
    $dokter = User::factory()->create(['peran' => Peran::Dokter]);
    Context::add('puskesmas_id', $dokter->puskesmas_id);
    $hari = now($dokter->puskesmas->zona_waktu)->toDateString();
    $poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan']);
    $pasien = Pasien::create(['no_rm' => '000001', 'nama' => 'Siti', 'jk' => 'P', 'tgl_lahir' => '1990-01-01', 'jaminan' => 'Umum']);
    $reg = Registrasi::create(['pasien_id' => $pasien->id, 'tanggal' => $hari, 'no_registrasi' => 'RJ-1', 'jaminan' => 'Umum', 'pj_nama' => 'Siti', 'pj_hubungan' => 'Pasien Sendiri']);
    $k = Kunjungan::create(['registrasi_id' => $reg->id, 'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'tanggal' => $hari, 'no_antrean' => 'A-001',
        'jaminan' => 'Umum', 'tahap' => TahapKunjungan::Menunggu, 'pj_nama' => 'Siti', 'pj_hubungan' => 'Pasien Sendiri']);
    $sebagai = fn (Peran $p) => $this->actingAs(User::factory()->create(['peran' => $p, 'puskesmas_id' => $dokter->puskesmas_id]))->withSession(['masuk_pada' => now()->timestamp]);

    $sebagai(Peran::Dokter)->get('/modul/antrean')->assertSee('Input Pemeriksaan');
    $sebagai(Peran::Perawat)->get('/modul/antrean?tab=3')->assertSee('A-001')->assertDontSee('Input Pemeriksaan');

    $periksa = Pemeriksaan::create(['kunjungan_id' => $k->id, 'pasien_id' => $pasien->id, 'keluhan_utama' => 'batuk', 'resep' => [['obat_id' => 'x', 'nama' => 'OBH', 'qty' => 1, 'aturan' => '3x1']], 'diagnosa' => [], 'tindakan' => []]);
    $sebagai(Peran::Dokter)->get('/modul/antrean')->assertSee('Edit Pemeriksaan');

    $periksa->update(['terkunci' => true]);
    $k->update(['tahap' => TahapKunjungan::Farmasi]);
    $sebagai(Peran::Apotek)->get('/modul/antrean')->assertSee('Proses Resep')->assertSee('Belum Diproses')->assertDontSee('Detail</button>', false);
    $this->post("/antrean/{$k->id}/tahap", ['tahap' => 'batal'])->assertForbidden();

    $k->update(['tahap' => TahapKunjungan::Kasir]);
    $sebagai(Peran::Kasir)->get('/modul/antrean')->assertSee('Input Pembayaran')->assertSee('Belum Dibayar')->assertDontSee('Lihat Resep');
    $this->get("/antrean/{$k->id}/asesmen")->assertForbidden();

    $sebagai(Peran::Lab)->get('/modul/antrean')->assertForbidden();
});

test('perawat, dokter, farmasi, dan kasir bisa memanggil pasien pada tahapnya masing-masing', function () {
    $dokter = User::factory()->create(['peran' => Peran::Dokter]);
    Context::add('puskesmas_id', $dokter->puskesmas_id);
    $dokter->puskesmas->forceFill(['layar_token' => str_repeat('a', 40)])->save();
    $hari = now($dokter->puskesmas->zona_waktu)->toDateString();
    $poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan']);
    $pasien = Pasien::create(['no_rm' => '000002', 'nama' => 'Siti', 'jk' => 'P', 'tgl_lahir' => '1990-01-01', 'jaminan' => 'Umum']);
    $reg = Registrasi::create(['pasien_id' => $pasien->id, 'tanggal' => $hari, 'no_registrasi' => 'RJ-2', 'jaminan' => 'Umum', 'pj_nama' => 'Siti', 'pj_hubungan' => 'Pasien Sendiri']);
    $k = Kunjungan::create(['registrasi_id' => $reg->id, 'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'tanggal' => $hari, 'no_antrean' => 'A-002',
        'jaminan' => 'Umum', 'tahap' => TahapKunjungan::Menunggu, 'pj_nama' => 'Siti', 'pj_hubungan' => 'Pasien Sendiri']);
    $panggil = fn (Peran $p) => $this->actingAs(User::factory()->create(['peran' => $p, 'puskesmas_id' => $dokter->puskesmas_id]))
        ->withSession(['masuk_pada' => now()->timestamp])->postJson("/antrean/{$k->id}/panggil");

    $panggil(Peran::Perawat)->assertOk()->assertJson(['poli' => 'Poli Umum']);
    $panggil(Peran::Dokter)->assertOk();
    $panggil(Peran::Kasir)->assertForbidden();

    $waktuPoli = $k->fresh()->dipanggil_at;
    $k->update(['tahap' => TahapKunjungan::Farmasi]);
    $panggil(Peran::Dokter)->assertForbidden();
    $panggil(Peran::Apotek)->assertOk()->assertJson(['poli' => 'Farmasi']);
    expect($k->fresh()->dipanggil_at->equalTo($waktuPoli))->toBeTrue();
    $this->getJson('/layar/'.str_repeat('a', 40).'/data')->assertJsonPath('dipanggil.poli', 'Farmasi')->assertJsonPath('dipanggil.nomor', 'A-002');

    $k->update(['tahap' => TahapKunjungan::Kasir]);
    $panggil(Peran::Kasir)->assertOk()->assertJson(['poli' => 'Kasir']);
});

test('dokter melihat ikon profil dan akun serta hanya bisa mengubah data dirinya', function () {
    $dokter = sebagai(Peran::Dokter);
    Context::add('puskesmas_id', $dokter->puskesmas_id);

    $this->get('/')->assertSee('Profil Dokter')->assertSee(route('profil'));
    $this->get('/profil-dokter')->assertOk()->assertSee('belum ditautkan');
    $this->put('/profil-dokter', ['nama' => 'X'])->assertNotFound();

    $nakes = Nakes::create(['nama' => 'dr. Lama', 'profesi' => 'Dokter Umum', 'kode_bpjs' => '111']);
    $nakes->user()->associate($dokter)->save();
    $lain = Nakes::create(['nama' => 'dr. Lain', 'profesi' => 'Dokter Umum']);

    $this->put('/profil-dokter', ['nama' => 'dr. Baru', 'sip' => 'SIP-1', 'icare_username' => 'u', 'icare_password' => 'p', 'kode_bpjs' => '999', 'profesi' => 'Bidan'])->assertSessionHasNoErrors();
    expect($nakes->fresh())->nama->toBe('dr. Baru')->kode_bpjs->toBe('111')->profesi->toBe('Dokter Umum')->icare_password->toBe('p')
        ->and($lain->fresh()->nama)->toBe('dr. Lain')
        ->and($dokter->fresh()->nama)->toBe('dr. Baru');

    sebagai(Peran::Perawat);
    $this->get('/')->assertDontSee('Profil Dokter');
    $this->get('/profil-dokter')->assertForbidden();
});

test('akun lama bisa ditautkan ke data nakes tanpa mengganti password', function () {
    $admin = sebagai(Peran::Admin);
    Context::add('puskesmas_id', $admin->puskesmas_id);
    $lama = User::factory()->create(['peran' => Peran::Dokter, 'puskesmas_id' => $admin->puskesmas_id]);

    $this->post('/konfigurasi/nakes', ['nama' => 'dr. Taut', 'profesi' => 'Dokter Umum', 'email' => $lama->email])->assertSessionHasNoErrors();
    expect(Nakes::where('nama', 'dr. Taut')->firstOrFail()->user?->is($lama))->toBeTrue()
        ->and($lama->fresh()->password)->toBe($lama->password);
});
