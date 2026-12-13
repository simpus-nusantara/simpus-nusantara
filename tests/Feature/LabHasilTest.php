<?php

use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Models\Kunjungan;
use App\Models\LabTindakan;
use App\Models\Pasien;
use App\Models\Pemeriksaan;
use App\Models\Poli;
use App\Models\Registrasi;
use App\Models\User;
use Database\Seeders\LabKatalogSeeder;
use Illuminate\Support\Facades\Context;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(LabKatalogSeeder::class);
    $this->lab = User::factory()->create(['peran' => Peran::Lab]);
    $this->actingAs($this->lab)->withSession(['masuk_pada' => now()->timestamp]);
    Context::add('puskesmas_id', $this->lab->puskesmas_id);

    $this->poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sakit', 'bpjs' => false]);
    $this->pasien = Pasien::create(['no_rm' => 'RM-0001', 'nama' => 'Budi Santoso', 'jk' => 'L', 'tgl_lahir' => '1990-05-10', 'jaminan' => 'Umum']);
    $reg = Registrasi::create(['pasien_id' => $this->pasien->id, 'tanggal' => today(), 'no_registrasi' => 'REG-1', 'jaminan' => 'Umum', 'pj_nama' => 'Budi', 'pj_hubungan' => 'Pasien Sendiri']);
    $this->kunjungan = Kunjungan::create([
        'registrasi_id' => $reg->id, 'pasien_id' => $this->pasien->id, 'poli_id' => $this->poli->id, 'tanggal' => today(), 'no_antrean' => 'A-001',
        'jaminan' => 'Umum', 'keluhan' => 'demam', 'tahap' => TahapKunjungan::Diperiksa, 'pj_nama' => 'Budi', 'pj_hubungan' => 'Pasien Sendiri',
    ]);
    LabTindakan::create(['katalog_kode' => 'HEM-001', 'kode' => 'HEM-001', 'nama' => 'Darah Rutin', 'kelompok' => 'Hematologi', 'tarif' => 0]);
    LabTindakan::create(['katalog_kode' => 'KIM-001', 'kode' => 'KIM-001', 'nama' => 'Gula Darah Sewaktu (GDS)', 'kelompok' => 'Kimia Klinik', 'tarif' => 0]);
    $this->p = Pemeriksaan::create([
        'kunjungan_id' => $this->kunjungan->id, 'pasien_id' => $this->pasien->id, 'keluhan_utama' => 'demam', 'diagnosa' => [], 'tindakan' => [], 'resep' => [],
        'lab_order' => [
            ['kode' => 'HEM-001', 'nama' => 'Darah Rutin', 'hasil' => '', 'satuan' => '', 'permintaan' => 1, 'dokter' => 'dr. Andi', 'waktu_order' => '11 Dec 2026 08:00'],
            ['kode' => 'KIM-001', 'nama' => 'Gula Darah Sewaktu (GDS)', 'hasil' => '', 'satuan' => '', 'permintaan' => 1, 'dokter' => 'dr. Andi', 'waktu_order' => '11 Dec 2026 08:00'],
        ],
    ]);
    $unitLab = Poli::create(['nama' => 'Laboratorium', 'awalan' => 'L', 'jenis' => 'Penunjang']);
    $this->lk = Kunjungan::create([
        'registrasi_id' => $reg->id, 'rujukan_dari_id' => $this->kunjungan->id, 'lab_permintaan' => 1, 'pasien_id' => $this->pasien->id, 'poli_id' => $unitLab->id,
        'tanggal' => today(), 'no_antrean' => 'L-001', 'jaminan' => 'Umum', 'keluhan' => 'demam', 'tahap' => TahapKunjungan::Menunggu, 'pj_nama' => 'Budi', 'pj_hubungan' => 'Pasien Sendiri',
    ]);
});

test('daftar permintaan lab menampilkan order yang menunggu hasil', function () {
    $this->get('/modul/lab')->assertOk()->assertSee('Budi Santoso')->assertSee('REG-1')->assertSee('0/2 selesai')->assertSee('Input Hasil');
    $this->get('/modul/lab?tab=selesai')->assertOk()->assertDontSee('Budi Santoso');
    $this->get('/modul/lab?q=tidak-ada')->assertOk()->assertDontSee('Budi Santoso');
    $this->get('/modul/lab?dari=2020-01-01&sampai=2020-01-02')->assertOk()->assertDontSee('Budi Santoso');
});

test('form hasil memuat parameter, satuan, dan nilai normal dari katalog', function () {
    $this->get("/lab/permintaan/{$this->lk->id}")->assertOk()
        ->assertSee('Hemoglobin')->assertSee('g/dL')->assertSee('L: 13,0–17,0; P: 12,0–15,0')->assertSee('Glukosa Sewaktu');
});

test('simpan hasil: tersimpan per parameter, status dan penanda otomatis', function () {
    // Darah Rutin punya 5 parameter, baru 2 diisi (Hb rendah untuk laki-laki): masih menunggu. GDS lengkap dan normal.
    $this->put("/lab/permintaan/{$this->lk->id}", ['hasil' => [0 => [0 => '11,5', 1 => '7.000'], 1 => [0 => '120']]])->assertRedirect("/lab/permintaan/{$this->lk->id}")->assertSessionHas('status');

    $order = $this->p->fresh()->lab_order;
    expect($order[0]['status'])->toBe('Menunggu')->and($order[0]['hasil'])->toBe('2/5 parameter')
        ->and($order[0]['parameter'][0])->toEqualCanonicalizing(['nama' => 'Hemoglobin', 'satuan' => 'g/dL', 'rujukan' => 'L: 13,0–17,0; P: 12,0–15,0', 'hasil' => '11,5', 'flag' => 'L'])
        ->and($order[0]['parameter'][1]['flag'])->toBeNull()
        ->and($order[1]['status'])->toBe('Selesai')->and($order[1]['hasil'])->toBe('120')->and($order[1]['satuan'])->toBe('mg/dL')->and($order[1]['kode'])->toBe('KIM-001');

    $this->get("/lab/permintaan/{$this->lk->id}")->assertOk()->assertSee('Rendah')->assertSee('11,5');
    $this->get('/modul/lab')->assertSee('1/2 selesai');

    // Lengkapi sisanya: seluruh order selesai dan pindah ke tab Selesai. Nilai yang tidak dikirim tetap.
    $this->put("/lab/permintaan/{$this->lk->id}", ['hasil' => [0 => [2 => '250.000', 3 => '40', 4 => '4,8']]])->assertSessionHasNoErrors();
    expect($this->p->fresh()->lab_order[0]['status'])->toBe('Selesai')->and($this->p->fresh()->lab_order[0]['parameter'][0]['hasil'])->toBe('11,5');
    $this->get('/modul/lab?tab=selesai')->assertSee('Budi Santoso')->assertSee('2/2 selesai')->assertSee('Lihat Hasil');
});

test('dokter melihat hasil di form pemeriksaan, dan order berhasil tidak terhapus lewat form dokter', function () {
    $dokter = User::factory()->create(['peran' => Peran::Dokter, 'puskesmas_id' => $this->lab->puskesmas_id]);
    $this->put("/lab/permintaan/{$this->lk->id}", ['hasil' => [1 => [0 => '120']]]);

    $this->actingAs($dokter);
    $this->get("/pemeriksaan/{$this->kunjungan->id}")->assertOk()->assertSee('Lihat Hasil')->assertSee('Menunggu hasil');

    // Dokter mengirim form tanpa order GDS: GDS yang sudah berhasil tetap ada.
    $this->put("/pemeriksaan/{$this->kunjungan->id}", ['keluhan_utama' => 'demam', 'aksi' => 'draft', 'lab_order' => [['kode' => 'HEM-001', 'nama' => 'Darah Rutin']]])->assertSessionHasNoErrors();
    expect(collect($this->p->fresh()->lab_order)->pluck('nama')->all())->toBe(['Darah Rutin', 'Gula Darah Sewaktu (GDS)'])
        ->and($this->p->fresh()->lab_order[1]['hasil'])->toBe('120');
});

test('order lama berupa teks bebas bisa diisi hasilnya sebagai satu parameter', function () {
    $this->p->update(['lab_order' => [['nama' => 'Tes Lama', 'hasil' => '', 'satuan' => '']]]);
    $this->get("/lab/permintaan/{$this->lk->id}")->assertOk()->assertSee('Tes Lama');
    $this->put("/lab/permintaan/{$this->lk->id}", ['hasil' => [0 => [0 => 'Positif']]])->assertSessionHasNoErrors();
    expect($this->p->fresh()->lab_order[0]['status'])->toBe('Selesai')->and($this->p->fresh()->lab_order[0]['hasil'])->toBe('Positif');
});

test('hanya peran lab yang boleh, dan pemeriksaan tanpa order lab dialihkan', function () {
    $loket = User::factory()->create(['peran' => Peran::Loket]);
    $this->actingAs($loket);
    $this->get('/modul/lab')->assertForbidden();
    $this->get("/lab/permintaan/{$this->lk->id}")->assertForbidden();
    $this->put("/lab/permintaan/{$this->lk->id}", [])->assertForbidden();

    $this->actingAs($this->lab);
    $this->p->update(['lab_order' => []]);
    $this->get("/lab/permintaan/{$this->lk->id}")->assertRedirect('/modul/lab');
});

test('hasil mencatat petugas lab dan waktunya; dokter pengorder tampil per permintaan', function () {
    $this->get("/lab/permintaan/{$this->lk->id}")->assertOk()->assertSee('Permintaan #1')->assertSee('dr. Andi');

    // Hanya pemeriksaan yang diisi yang mendapat petugas.
    $this->put("/lab/permintaan/{$this->lk->id}", ['hasil' => [1 => [0 => '120']]]);
    $order = $this->p->fresh()->lab_order;
    expect($order[1]['petugas'])->toBe($this->lab->nama)->and($order[1]['waktu_hasil'])->not->toBeEmpty()->and($order[0])->not->toHaveKey('petugas');

    $this->get('/modul/lab')->assertOk()->assertSee('Petugas: '.$this->lab->nama)->assertSee('dr. Andi');
});

test('kunjungan lab tampil di daftar kunjungan dan tidak di antrean dokter; tahap mengikuti hasil', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Admin, 'puskesmas_id' => $this->lab->puskesmas_id]))->get('/modul/pendaftaran?tab=3')->assertOk()->assertSee('L-001')->assertSee('Isi Hasil Lab');
    $this->actingAs($this->lab);
    $this->actingAs(User::factory()->create(['peran' => Peran::Dokter, 'puskesmas_id' => $this->lab->puskesmas_id]))->get("/pemeriksaan/{$this->lk->id}")->assertRedirect("/lab/permintaan/{$this->lk->id}");
    $this->actingAs($this->lab);

    // Sebagian terisi: sedang dikerjakan; semua lengkap: selesai.
    $this->put("/lab/permintaan/{$this->lk->id}", ['hasil' => [1 => [0 => '120']]]);
    expect($this->lk->fresh()->tahap)->toBe(TahapKunjungan::Diperiksa);
    $this->put("/lab/permintaan/{$this->lk->id}", ['hasil' => [0 => [0 => '14', 1 => '7.000', 2 => '40', 3 => '250.000', 4 => '5']]]);
    expect($this->lk->fresh()->tahap)->toBe(TahapKunjungan::Selesai);
});

test('lembar cetak hasil memuat kop, pasien, dokter perujuk, hasil, dan petugas', function () {
    $this->put("/lab/permintaan/{$this->lk->id}", ['hasil' => [1 => [0 => '120']]]);

    $r = $this->get("/lab/permintaan/{$this->lk->id}/cetak")->assertOk()
        ->assertSee($this->lab->puskesmas->nama)->assertSee('Hasil Pemeriksaan Laboratorium')
        ->assertSee('Budi Santoso')->assertSee('RM-0001')->assertSee('REG-1')
        ->assertSee('Dokter Perujuk')->assertSee('dr. Andi')->assertSee('Petugas Laboratorium')->assertSee($this->lab->nama)
        ->assertSee('Gula Darah Sewaktu (GDS)')->assertSee('Hemoglobin')->assertSee('HASIL BELUM LENGKAP');
    $this->get("/lab/permintaan/{$this->lk->id}")->assertSee('Cetak Hasil');

    $loket = User::factory()->create(['peran' => Peran::Loket, 'puskesmas_id' => $this->lab->puskesmas_id]);
    $this->actingAs($loket)->get("/lab/permintaan/{$this->lk->id}/cetak")->assertForbidden();
});

test('daftar kunjungan menampilkan tombol lihat resep beserta isinya', function () {
    $this->p->update(['resep' => [['obat_id' => 'x', 'nama' => 'Parasetamol 500 mg', 'kode' => 'PCT', 'qty' => 10, 'aturan' => '3x1 sesudah makan']]]);
    $this->kunjungan->update(['tahap' => TahapKunjungan::Farmasi]);
    $admin = User::factory()->create(['peran' => Peran::Admin, 'puskesmas_id' => $this->lab->puskesmas_id]);

    $this->actingAs($admin)->get('/modul/antrean?tab=4')->assertOk()->assertSee('Lihat Resep')->assertSee('Parasetamol 500 mg', false)->assertSee('3x1 sesudah makan', false)
        ->assertSee('resep-masuk?id='.$this->p->id, false);
    $this->get('/modul/antrean?tab=3')->assertOk()->assertDontSee('Lihat Resep');
});

test('setelah farmasi: umum dengan tagihan ke kasir, tanpa tagihan atau BPJS langsung selesai', function (string $jaminan, array $tindakan, TahapKunjungan $tujuan) {
    $this->p->update(['resep' => [['obat_id' => 'x', 'nama' => 'Parasetamol 500 mg', 'kode' => 'PCT', 'qty' => 10, 'aturan' => '3x1']], 'tindakan' => $tindakan]);
    $this->kunjungan->update(['tahap' => TahapKunjungan::Farmasi, 'jaminan' => $jaminan]);
    $admin = User::factory()->create(['peran' => Peran::Admin, 'puskesmas_id' => $this->lab->puskesmas_id]);

    $this->actingAs($admin)->get('/modul/antrean?tab=4')->assertSee('Tandai Selesai Diproses')->assertSee('\\u0022serah\\u0022:\\u0022http', false);
    $this->post("/farmasi/resep-masuk/{$this->p->id}/serah")->assertRedirect()->assertSessionHas('status');

    expect($this->p->fresh()->obat_diserahkan_at)->not->toBeNull()->and($this->kunjungan->fresh()->tahap)->toBe($tujuan);
    $this->post("/farmasi/resep-masuk/{$this->p->id}/serah")->assertSessionHas('galat');
})->with([
    'umum, ada tagihan' => ['Umum', [['kode' => 'T1', 'nama' => 'Tindakan', 'tarif' => 15000, 'qty' => 2]], TahapKunjungan::Kasir],
    'umum, tagihan nol' => ['Umum', [], TahapKunjungan::Selesai],
    'bpjs, ada tagihan' => ['BPJS', [['kode' => 'T1', 'nama' => 'Tindakan', 'tarif' => 15000, 'qty' => 2]], TahapKunjungan::Selesai],
]);
