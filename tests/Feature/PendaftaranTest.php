<?php

use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Models\Asesmen;
use App\Models\AturanPakai;
use App\Models\Gudang;
use App\Models\GudangItem;
use App\Models\Kunjungan;
use App\Models\LabTindakan;
use App\Models\Nakes;
use App\Models\Obat;
use App\Models\Pasien;
use App\Models\Pemeriksaan;
use App\Models\Poli;
use App\Models\Registrasi;
use App\Models\Tarif;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

beforeEach(function () {
    $this->withoutVite();
    $this->admin = User::factory()->create(['peran' => Peran::Admin]);
    $this->actingAs($this->admin)->withSession(['masuk_pada' => now()->timestamp]);
    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    DB::table('wilayah')->insert(['kode' => 'WIL1', 'nama' => 'Desa Uji', 'level' => 4]);
    $this->poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan']);
});

function dataPasien(array $isi = []): array
{
    return ['nama' => 'Siti Aminah', 'nik' => '0000000000000000', 'jk' => 'P', 'tempat_lahir' => 'Bogor', 'tgl_lahir' => '1990-05-17',
        'alamat' => 'Jl. Melati', 'wilayah_kode' => 'WIL1', ...$isi];
}

function pasienBaru(array $isi = []): Pasien
{
    test()->post('/pendaftaran/pasien', dataPasien($isi))->assertSessionHasNoErrors();

    return Pasien::where('nama', dataPasien($isi)['nama'])->orderByDesc('no_rm')->firstOrFail();
}

function daftarkan(Pasien $pasien, array $isi = [])
{
    $item = ['poli_id' => $isi['poli_id'] ?? test()->poli->id, 'nakes_id' => $isi['nakes_id'] ?? null];

    return test()->post("/pendaftaran/pasien/{$pasien->id}/kunjungan", ['items' => $isi['items'] ?? [$item], 'jaminan' => 'Umum', 'keluhan' => 'demam', ...array_diff_key($isi, array_flip(['poli_id', 'nakes_id', 'items']))]);
}

test('No. RM berurutan dan NIK unik kecuali tanpa identitas', function () {
    expect(pasienBaru(['nik' => '3201010101010001'])->no_rm)->toBe('RM-000001');
    $this->post('/pendaftaran/pasien', dataPasien(['nik' => '3201010101010001']))->assertSessionHasErrors('nik');

    pasienBaru(['nama' => 'Tanpa A', 'nik' => '0000000000000000']);
    expect(pasienBaru(['nama' => 'Tanpa B', 'nik' => '0000000000000000'])->no_rm)->toBe('RM-000003');
});

test('pencarian, detail, dan ubah pasien', function () {
    $pasien = pasienBaru();

    $this->get('/pendaftaran/pasien?q=17-05-1990')->assertSee('Siti Aminah');
    $this->get("/pendaftaran/pasien/{$pasien->id}")->assertOk()->assertSee($pasien->no_rm);
    $this->get("/pendaftaran/pasien/{$pasien->id}/ubah")->assertOk();
    $this->get('/pendaftaran/pasien/baru')->assertOk();
    $this->put("/pendaftaran/pasien/{$pasien->id}", dataPasien(['no_bpjs' => '0001234567890']))->assertSessionHasNoErrors();
    $this->put("/pendaftaran/pasien/{$pasien->id}/alergi", ['alergi' => 'Penisilin'])->assertSessionHasNoErrors();
    expect($pasien->fresh()->only('alergi', 'jaminan'))->toEqual(['alergi' => 'Penisilin', 'jaminan' => 'BPJS']);
    $this->get('/pendaftaran/daftar?q=Siti')->assertOk()->assertSee('Pilih');
    $this->get("/pendaftaran/daftar?pasien={$pasien->id}")->assertOk()->assertSee('Penanggung Jawab');
    $this->get('/pendaftaran/pasien?urut=umur')->assertOk()->assertSee('Desa Uji');
    $this->assertDatabaseHas('audit_log', ['aksi' => 'lihat', 'entitas_id' => $pasien->no_rm]);
});

test('nomor antrean berurutan dan tidak bisa daftar ganda di poli yang sama', function () {
    $a = pasienBaru();
    $b = pasienBaru(['nama' => 'Budi']);

    daftarkan($a)->assertSessionHasNoErrors();
    daftarkan($a)->assertSessionHasErrors('items');
    daftarkan($b)->assertSessionHasNoErrors();

    expect(Kunjungan::orderBy('no_antrean')->pluck('no_antrean')->all())->toBe(['A-001', 'A-002']);
    $this->get('/modul/pendaftaran')->assertSee('A-002');
    $this->get('/pendaftaran/tiket/'.Kunjungan::where('no_antrean', 'A-002')->value('registrasi_id'))->assertOk()->assertSee('1 antrean di depan')->assertSee('REG-');
});

test('alur antrean mengikuti urutan asesmen lalu dokter', function () {
    daftarkan(pasienBaru());
    $k = Kunjungan::firstOrFail();
    $ke = fn (string $tahap) => $this->post("/antrean/{$k->id}/tahap", ['tahap' => $tahap]);

    $ke('dipanggil')->assertSessionHas('galat');
    $this->get('/modul/antrean?tab=1')->assertOk()->assertSee('Panggil Asesmen');
    $ke('asesmen')->assertSessionHas('status');
    $ke('menunggu')->assertSessionHas('status');
    $ke('dipanggil')->assertSessionHas('status');
    $ke('batal')->assertSessionHas('galat');
    expect($k->fresh()->tahap)->toBe(TahapKunjungan::Dipanggil);
});

test('keluhan wajib, BPJS butuh nomor kartu, dan tanggal tidak boleh di depan', function () {
    $pasien = pasienBaru();

    daftarkan($pasien, ['keluhan' => ''])->assertSessionHasErrors('keluhan');
    daftarkan($pasien, ['jaminan' => 'BPJS'])->assertSessionHasErrors('no_bpjs');
    daftarkan($pasien, ['tanggal' => now()->addDays(2)->toDateString()])->assertSessionHasErrors('tanggal');
    daftarkan($pasien, ['tanggal' => '2026-01-05', 'jaminan' => 'BPJS', 'no_bpjs' => '0001234567890'])->assertSessionHasNoErrors();
    $this->get('/modul/pendaftaran?dari=2026-01-05&sampai=2026-01-05')->assertSee('05-01-2026');
});

test('loket bisa menjalankan alur dan membatalkan, tetapi tidak lewat rute antrean', function () {
    daftarkan(pasienBaru());
    $k = Kunjungan::firstOrFail();
    $this->actingAs(User::factory()->create(['peran' => Peran::Loket, 'puskesmas_id' => $this->admin->puskesmas_id]));

    $this->post("/antrean/{$k->id}/tahap", ['tahap' => 'asesmen'])->assertForbidden();
    $this->put("/pendaftaran/kunjungan/{$k->id}", ['keluhan' => 'batuk'])->assertSessionHas('status');
    $this->post("/pendaftaran/kunjungan/{$k->id}/tahap", ['tahap' => 'batal'])->assertSessionHas('status');
});

test('puskesmas lain tidak bisa membuka pasien atau mengubah antrean', function () {
    daftarkan($pasien = pasienBaru());
    $k = Kunjungan::firstOrFail();
    $this->actingAs(User::factory()->create(['peran' => Peran::Admin]));

    $this->get("/pendaftaran/pasien/{$pasien->id}")->assertNotFound();
    $this->get('/pendaftaran/pasien')->assertDontSee('Siti Aminah');
    $this->post("/antrean/{$k->id}/tahap", ['tahap' => 'asesmen'])->assertNotFound();
    $this->post('/pendaftaran/pasien', dataPasien(['nama' => 'Lain']))->assertSessionHasNoErrors();
    $this->assertDatabaseHas('pasien', ['nama' => 'Lain', 'no_rm' => 'RM-000001']);
});

test('layar antrean publik menampilkan panggilan milik puskesmasnya', function () {
    daftarkan(pasienBaru());
    foreach (['asesmen', 'menunggu', 'dipanggil'] as $tahap) {
        $this->post('/antrean/'.Kunjungan::firstOrFail()->id.'/tahap', ['tahap' => $tahap]);
    }
    $this->get('/modul/display')->assertOk();
    $token = $this->admin->puskesmas->fresh()->layar_token;
    auth()->logout();
    Context::forget('puskesmas_id');

    $this->get("/layar/{$token}")->assertOk();
    $this->getJson("/layar/{$token}/data")->assertOk()
        ->assertJsonPath('dipanggil.nomor', 'A-001')
        ->assertJsonPath('poli.0.sedang', 'A-001')
        ->assertJsonPath('dipanggil.nama', Kunjungan::withoutGlobalScopes()->firstOrFail()->pasien()->withoutGlobalScopes()->value('nama'))
        ->assertDontSee('RM-');
    $this->getJson('/layar/salah/data')->assertNotFound();
});

test('poli yang sudah dikunjungi diarsipkan, bukan dihapus', function () {
    daftarkan(pasienBaru());

    $this->delete("/konfigurasi/poli/{$this->poli->id}");
    expect($this->poli->fresh()->arsip)->toBeTrue();
});

test('panggil asesmen mengarah ke form tanda vital, dan menyimpannya memajukan antrean', function () {
    daftarkan(pasienBaru());
    $k = Kunjungan::firstOrFail();
    $ttv = ['keluhan' => 'demam', 'suhu' => '36.5', 'kesadaran' => 'Compos mentis', 'tinggi_badan' => '155', 'berat_badan' => '60',
        'sistole' => '120', 'diastole' => '80', 'respiratory_rate' => '22', 'heart_rate' => '78'];

    $this->get("/antrean/{$k->id}/asesmen")->assertRedirect('/modul/antrean');
    $this->post("/antrean/{$k->id}/tahap", ['tahap' => 'asesmen'])->assertRedirect()->assertSessionHas('status');
    expect($k->fresh()->tahap)->toBe(TahapKunjungan::Asesmen);
    $k->fresh()->update(['tahap' => TahapKunjungan::Terdaftar]);
    $this->get('/modul/pendaftaran?tab=1')->assertSee('Panggil Asesmen')->assertSee('Isi Asesmen');
    $this->post("/antrean/{$k->id}/tahap", ['tahap' => 'asesmen', 'isi' => 1])->assertRedirect("/antrean/{$k->id}/asesmen");
    $this->get("/antrean/{$k->id}/asesmen")->assertOk()->assertSee('Pemeriksaan Tanda Tanda Vital');
    $this->get("/antrean/{$k->id}/asesmen")->assertSee('Keluhan Pasien')->assertSee('>demam</textarea>', false);
    $this->get('/modul/antrean?tab=2')->assertSee('Isi Asesmen')->assertDontSee('Asesmen Selesai');

    $this->put("/antrean/{$k->id}/asesmen", [...$ttv, 'suhu' => '50'])->assertSessionHasErrors('suhu');
    $this->put("/antrean/{$k->id}/asesmen", [...$ttv, 'keluhan' => ''])->assertSessionHasErrors('keluhan');
    expect($k->fresh()->tahap)->toBe(TahapKunjungan::Asesmen);

    $this->put("/antrean/{$k->id}/asesmen", $ttv)->assertRedirect('/modul/antrean?tab=3');
    expect($k->fresh())->tahap->toBe(TahapKunjungan::Menunggu)->keluhan->toBe('demam');
    $this->get('/modul/pendaftaran?tab=3')->assertSee('Isi Pemeriksaan');
    $this->assertDatabaseHas('asesmen', ['registrasi_id' => $k->registrasi_id, 'pasien_id' => $k->pasien_id, 'suhu' => 36.5, 'kesadaran' => 'Compos mentis', 'tinggi_badan' => 155, 'berat_badan' => 60,
        'sistole' => 120, 'diastole' => 80, 'respiratory_rate' => 22, 'heart_rate' => 78]);
    $this->put("/antrean/{$k->id}/asesmen", $ttv)->assertSessionHas('galat');
});

test('asesmen kunjungan puskesmas lain tidak bisa dibuka', function () {
    daftarkan(pasienBaru());
    $k = Kunjungan::firstOrFail();
    $this->post("/antrean/{$k->id}/tahap", ['tahap' => 'asesmen']);
    $this->actingAs(User::factory()->create(['peran' => Peran::Admin]));

    $this->get("/antrean/{$k->id}/asesmen")->assertNotFound();
});

function berkasExcel(array $baris): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'pasien').'.xlsx';
    $w = new Writer;
    $w->openToFile($path);
    foreach ($baris as $b) {
        $w->addRow(Row::fromValues($b));
    }
    $w->close();

    return new UploadedFile($path, 'pasien.xlsx', null, null, true);
}

test('ekspor Excel memuat pasien aktif lengkap dengan judul kolom', function () {
    pasienBaru(['nama' => 'Budi Santoso', 'nik' => '3201010101010001']);

    $r = $this->get('/pendaftaran/pasien/ekspor');
    $r->assertOk()->assertDownload();
    ob_start();
    $r->baseResponse->sendContent();
    $isi = ob_get_clean();
    $path = tempnam(sys_get_temp_dir(), 'eks').'.xlsx';
    file_put_contents($path, $isi);

    $reader = new Reader;
    $reader->open($path);
    $baris = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $baris[] = $row->toArray();
        }
    }
    $reader->close();

    expect($baris)->toHaveCount(2)->and($baris[0][0])->toBe('No. RM')->and($baris[1][1])->toBe('3201010101010001')->and($baris[1][5])->toBe('Budi Santoso');
});

test('impor Excel menambah pasien valid dan melaporkan baris yang ditolak', function () {
    $judul = ['NIK', 'No. KK', 'Hubungan Keluarga', 'No. BPJS', 'Nama', 'Jenis Kelamin (L/P)', 'Tempat Lahir', 'Tanggal Lahir (YYYY-MM-DD)', 'Golongan Darah', 'Alamat', 'RT', 'RW', 'Kode Wilayah Desa', 'Telepon', 'Alergi'];
    $baris = fn (string $nik, string $nama, string $jk = 'P', string $wilayah = 'WIL1') => [$nik, '', '', '', $nama, $jk, 'Bogor', '1990-05-17', '', 'Jl. Melati', '', '', $wilayah, '', ''];
    pasienBaru(['nik' => '3201010101010009']);

    $berkas = berkasExcel([$judul, $baris('3201010101010001', 'Ani'), $baris('3201010101010009', 'Ganda'), $baris('123', 'NikPendek'), $baris('3201010101010002', 'Salah Wilayah', 'P', 'XXX'), $baris('3201010101010003', 'Budi', 'L')]);

    $this->post('/pendaftaran/pasien/impor', ['berkas' => $berkas])->assertSessionHas('status', '2 pasien diimpor, 3 baris dilewati.')
        ->assertSessionHas('galat_impor', fn (array $g) => count($g) === 3 && str_starts_with($g[0], 'Baris 3'));
    expect(Pasien::where('nama', 'Ani')->exists())->toBeTrue()->and(Pasien::count())->toBe(3);
    // No. RM berlanjut dari nomor terakhir.
    expect(Pasien::where('nama', 'Budi')->value('no_rm'))->toBe('RM-000003');
});

test('impor menolak berkas dengan judul kolom yang salah', function () {
    $this->post('/pendaftaran/pasien/impor', ['berkas' => berkasExcel([['A', 'B'], ['1', '2']])])->assertSessionHas('galat');
    expect(Pasien::count())->toBe(0);
});

test('templat impor dapat diunduh', function () {
    $this->get('/pendaftaran/pasien/templat')->assertOk()->assertDownload('templat-impor-pasien.xlsx');
});

test('dokter mengisi pemeriksaan: draft, lalu selesai mengunci dan meneruskan ke farmasi', function () {
    daftarkan(pasienBaru());
    $k = Kunjungan::firstOrFail();
    $k->update(['tahap' => TahapKunjungan::Menunggu]);
    DB::table('icd10')->insert(['kode' => 'J00', 'nama_en' => 'Common cold', 'nama_id' => 'Selesma']);
    $obat = Obat::create(['kode' => 'OBT9', 'nama' => 'Paracetamol 500 mg', 'sediaan' => 'Tablet', 'tipe' => 'Obat', 'satuan_besar' => 'Box', 'isi' => 100, 'satuan_kecil' => 'Tablet', 'stok_minimum' => 10]);
    $tarif = Tarif::create(['kode' => 'TM-1', 'nama' => 'Hecting', 'kategori' => 'Tindakan', 'sarana' => 10000, 'pelayanan' => 5000]);

    $this->get('/modul/pemeriksaan')->assertOk()->assertSee('Isi Pemeriksaan');
    $this->get("/pemeriksaan/{$k->id}")->assertOk()->assertSee('Keluhan Utama')->assertSee('Resep Obat');
    $this->get('/pemeriksaan/icd?q=sele')->assertOk()->assertJsonFragment(['kode' => 'J00', 'nama' => 'Selesma']);

    LabTindakan::create(['katalog_kode' => null, 'kode' => 'HEM-001', 'nama' => 'Darah Rutin', 'kelompok' => 'Hematologi', 'tarif' => 0]);
    $dokter = Nakes::create(['nama' => 'dr. Pulang', 'profesi' => 'Dokter Umum']);
    $isi = [
        'keluhan_utama' => 'batuk pilek 3 hari',
        'diagnosa' => [['kode' => 'J00']],
        'tindakan' => [['kode' => 'TM-1', 'qty' => 2]],
        'resep' => [['obat_id' => $obat->id, 'qty' => 10, 'aturan' => '3x1 sesudah makan']],
        'lab_order' => [['kode' => 'HEM-001', 'nama' => 'apa saja']],
        'status_pulang' => 'Berobat Jalan', 'pemberi_layanan_id' => $dokter->id, 'prognosa' => 'Sanam (Sembuh)', 'pulang_tgl' => now()->toDateString(), 'pulang_jam' => '14:20', 'rencana_kontrol' => 0,
        'suhu' => '37.2', 'kesadaran' => 'Compos mentis', 'tinggi_badan' => '160', 'berat_badan' => '55', 'sistole' => '110', 'diastole' => '70', 'respiratory_rate' => '20', 'heart_rate' => '80',
    ];

    $this->put("/pemeriksaan/{$k->id}", [...$isi, 'suhu' => '37.2', 'sistole' => '', 'aksi' => 'draft'])->assertSessionHasErrors('sistole');

    $this->put("/pemeriksaan/{$k->id}", [...$isi, 'aksi' => 'selesai', 'diagnosa' => []])->assertSessionHasErrors('diagnosa');
    $this->put("/pemeriksaan/{$k->id}", [...$isi, 'aksi' => 'draft'])->assertSessionHasNoErrors();
    expect($k->fresh()->tahap)->toBe(TahapKunjungan::Diperiksa)->and(Pemeriksaan::firstOrFail())
        ->keluhan_utama->toBe('batuk pilek 3 hari')->terkunci->toBeFalse();

    $this->put("/pemeriksaan/{$k->id}", [...$isi, 'diagnosa' => [['kode' => 'XXX']], 'aksi' => 'draft'])->assertSessionHasErrors('diagnosa.0.kode');

    $this->put("/pemeriksaan/{$k->id}", [...$isi, 'aksi' => 'selesai'])->assertRedirect('/modul/antrean')->assertSessionHas('status');
    $p = Pemeriksaan::firstOrFail();
    expect($k->fresh()->tahap)->toBe(TahapKunjungan::Farmasi)->and($p->terkunci)->toBeTrue()
        ->and($p->diagnosa[0])->toBe(['kode' => 'J00', 'nama' => 'Selesma', 'jenis' => 'Primer'])
        ->and($p->tindakan[0]['tarif'])->toBe(15000)->and($p->tindakan[0]['qty'])->toBe(2)
        ->and($p->resep[0]['nama'])->toBe('Paracetamol 500 mg')
        ->and($p->lab_order[0]['nama'])->toBe('Darah Rutin')->and($p->lab_order[0]['kode'])->toBe('HEM-001')
        ->and($p->status_pulang)->toBe('Berobat Jalan')->and($p->pemberi_layanan_id)->toBe($dokter->id)
        ->and(Asesmen::firstOrFail()->suhu)->toEqual('37.2');

    $this->put("/pemeriksaan/{$k->id}", [...$isi, 'keluhan_utama' => 'diubah', 'aksi' => 'draft'])->assertSessionHas('galat');
    expect($p->fresh()->keluhan_utama)->toBe('batuk pilek 3 hari');
    $this->get("/pemeriksaan/{$k->id}")->assertOk()->assertSee('sudah selesai dan dikunci');

    // Farmasi: resep masuk, serahkan obat memotong stok (tidak di bawah nol) dan meneruskan pasien.
    $gudang = Gudang::create(['kode' => 'GD1', 'nama' => 'Gudang Utama']);
    $item = GudangItem::create(['gudang_id' => $gudang->id, 'obat_id' => $obat->id, 'stok' => 4]);
    $this->get('/farmasi/resep-masuk')->assertOk()->assertSee('1 item obat')->assertSee('Paracetamol 500 mg')->assertSee('Serahkan Obat');
    $this->post("/farmasi/resep-masuk/{$p->id}/serah")->assertSessionHas('status');
    expect($item->fresh()->stok)->toBe(0)->and($k->fresh()->tahap)->toBe($k->jaminan === 'BPJS' ? TahapKunjungan::Selesai : TahapKunjungan::Kasir)->and($p->fresh()->obat_diserahkan_at)->not->toBeNull();
    $this->post("/farmasi/resep-masuk/{$p->id}/serah")->assertSessionHas('galat');
});

test('rujuk internal: registrasi sama, nomor antrean terakhir poli tujuan, langsung menunggu dokter', function () {
    $kia = Poli::create(['nama' => 'Poli KIA', 'awalan' => 'K', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sakit', 'bpjs' => false]);
    $imunisasi = Poli::create(['nama' => 'Imunisasi', 'awalan' => 'I', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sehat', 'bpjs' => true]);
    $pasien = pasienBaru();
    daftarkan($pasien);
    $asal = Kunjungan::firstOrFail();
    $asal->update(['tahap' => TahapKunjungan::Menunggu]);
    // Pasien lain sudah mengantre di KIA: nomor rujukan harus melanjutkan nomor terakhir.
    daftarkan(pasienBaru(['nama' => 'Pasien Lain']), ['poli_id' => $kia->id]);

    $this->get("/pemeriksaan/{$asal->id}")->assertOk()->assertSee('Rujuk Internal');
    $this->postJson("/pemeriksaan/{$asal->id}/rujuk-internal", ['poli_id' => $kia->id, 'catatan' => 'ibu hamil'])
        ->assertOk()->assertJsonPath('rujukan.no_antrean', 'K-002')->assertJsonPath('rujukan.status', 'Menunggu Dokter');

    $baru = Kunjungan::where('rujukan_dari_id', $asal->id)->firstOrFail();
    expect($baru->registrasi_id)->toBe($asal->registrasi_id)
        ->and($baru->poli_id)->toBe($kia->id)->and($baru->tahap)->toBe(TahapKunjungan::Menunggu)
        ->and($baru->keluhan)->toBe('demam')->and($baru->rujukan_catatan)->toBe('ibu hamil')
        ->and(Registrasi::where('pasien_id', $pasien->id)->count())->toBe(1);

    // Form poli tujuan menampilkan asal rujukan; poli asal menampilkan daftar rujukan.
    $this->get("/pemeriksaan/{$baru->id}")->assertOk()->assertSee('Rujukan internal')->assertSee('ibu hamil');

    // Poli sehat tidak bisa menjadi tujuan rujuk internal, dan tidak ditawarkan di form.
    $this->postJson("/pemeriksaan/{$asal->id}/rujuk-internal", ['poli_id' => $imunisasi->id])->assertUnprocessable()->assertJsonValidationErrors('poli_id');
    $this->get("/pemeriksaan/{$asal->id}")->assertDontSee('Imunisasi');

    // Tidak boleh dirujuk dua kali ke poli yang sama, ke poli asal, atau setelah dikunci.
    $this->postJson("/pemeriksaan/{$asal->id}/rujuk-internal", ['poli_id' => $kia->id])->assertUnprocessable()->assertJsonValidationErrors('poli_id');
    $this->postJson("/pemeriksaan/{$asal->id}/rujuk-internal", ['poli_id' => $asal->poli_id])->assertUnprocessable();
    $this->postJson("/pemeriksaan/{$asal->id}/rujuk-internal", [])->assertUnprocessable()->assertJsonValidationErrors('poli_id');
    $asal->update(['tahap' => TahapKunjungan::Farmasi]);
    $this->postJson("/pemeriksaan/{$asal->id}/rujuk-internal", ['poli_id' => $kia->id])->assertStatus(409);
});

test('order lab wajib dari master lab puskesmas; order lama tetap dipertahankan', function () {
    daftarkan(pasienBaru());
    $k = Kunjungan::firstOrFail();
    $k->update(['tahap' => TahapKunjungan::Menunggu]);
    $dokter = Nakes::create(['nama' => 'dr. Lab', 'profesi' => 'Dokter Umum']);
    LabTindakan::create(['kode' => 'GDS', 'nama' => 'Gula Darah Sewaktu', 'kelompok' => 'Kimia Klinik', 'tarif' => 0]);
    LabTindakan::create(['kode' => 'ASM', 'nama' => 'Asam Urat', 'kelompok' => 'Kimia Klinik', 'tarif' => 0, 'arsip' => true]);
    $dasar = ['keluhan_utama' => 'pusing', 'aksi' => 'draft'];

    $this->get("/pemeriksaan/{$k->id}")->assertOk()->assertSee('Gula Darah Sewaktu')->assertDontSee('Asam Urat');

    // Teks bebas, kode tidak dikenal, dan tindakan yang diarsipkan ditolak.
    foreach ([['nama' => 'Ketik Sendiri'], ['kode' => 'XXX', 'nama' => 'X'], ['kode' => 'ASM', 'nama' => 'Asam Urat']] as $l) {
        $this->put("/pemeriksaan/{$k->id}", [...$dasar, 'lab_order' => [$l]])->assertSessionHasErrors('lab_order');
    }

    $this->put("/pemeriksaan/{$k->id}", [...$dasar, 'lab_order' => [['kode' => 'GDS', 'nama' => 'dikirim klien']]])->assertSessionHasNoErrors();
    $p = Pemeriksaan::firstOrFail();
    expect($p->lab_order)->toHaveCount(1)->and($p->lab_order[0])->toMatchArray(['kode' => 'GDS', 'nama' => 'Gula Darah Sewaktu', 'hasil' => '', 'permintaan' => 1])
        ->and($p->lab_order[0]['dokter'])->not->toBe('')->and($p->lab_order[0]['waktu_order'])->not->toBe('');

    // Order yang sudah ada tetap diterima walau tindakannya kemudian diarsipkan; hasil tidak hilang.
    $p->update(['lab_order' => [['kode' => 'GDS', 'nama' => 'Gula Darah Sewaktu', 'hasil' => '110', 'satuan' => 'mg/dL']]]);
    LabTindakan::where('kode', 'GDS')->update(['arsip' => true]);
    $this->put("/pemeriksaan/{$k->id}", [...$dasar, 'lab_order' => [['kode' => 'GDS', 'nama' => 'Gula Darah Sewaktu']]])->assertSessionHasNoErrors();
    expect($p->fresh()->lab_order[0]['hasil'])->toBe('110');
});

test('satu permintaan lab berisi beberapa pemeriksaan; tambah berikutnya jadi permintaan baru', function () {
    daftarkan(pasienBaru());
    $k = Kunjungan::firstOrFail();
    $k->update(['tahap' => TahapKunjungan::Menunggu]);
    // Puskesmas yang sudah punya poli bernama Laboratorium memakainya, bukan membuat yang kedua.
    $ada = Poli::create(['nama' => 'LABORATORIUM', 'awalan' => 'L', 'jenis' => 'Pelayanan']);
    foreach ([['GDS', 'Gula Darah Sewaktu'], ['ASM', 'Asam Urat'], ['KOL', 'Kolesterol Total']] as [$kode, $nama]) {
        LabTindakan::create(['kode' => $kode, 'nama' => $nama, 'kelompok' => 'Kimia Klinik', 'tarif' => 0]);
    }
    $dasar = ['keluhan_utama' => 'pusing', 'aksi' => 'draft'];

    $this->put("/pemeriksaan/{$k->id}", [...$dasar, 'lab_order' => [
        ['kode' => 'GDS', 'nama' => 'x', 'permintaan' => 'baru-1'],
        ['kode' => 'ASM', 'nama' => 'x', 'permintaan' => 'baru-1'],
    ]])->assertSessionHasNoErrors();
    expect(collect(Pemeriksaan::firstOrFail()->lab_order)->pluck('permintaan')->all())->toBe([1, 1]);

    $this->put("/pemeriksaan/{$k->id}", [...$dasar, 'lab_order' => [
        ['kode' => 'GDS', 'nama' => 'Gula Darah Sewaktu', 'permintaan' => '1'],
        ['kode' => 'ASM', 'nama' => 'Asam Urat', 'permintaan' => '1'],
        ['kode' => 'KOL', 'nama' => 'x', 'permintaan' => 'baru-2'],
    ]])->assertSessionHasNoErrors();
    expect(collect(Pemeriksaan::firstOrFail()->lab_order)->pluck('permintaan')->all())->toBe([1, 1, 2]);

    // Tiap permintaan jadi kunjungan ke unit Laboratorium (registrasi sama), bukan antrean dokter.
    $lab = Kunjungan::whereNotNull('lab_permintaan')->orderBy('lab_permintaan')->get();
    expect($lab->pluck('lab_permintaan')->all())->toBe([1, 2])->and($lab[0]->rujukan_dari_id)->toBe($k->id)->and($lab[0]->registrasi_id)->toBe($k->registrasi_id)
        ->and($lab[0]->tahap)->toBe(TahapKunjungan::Menunggu)->and($lab[0]->no_antrean)->toBe('L-001')->and($lab[1]->no_antrean)->toBe('L-002');
    expect($lab[0]->poli_id)->toBe($ada->id);
    $this->get('/pemeriksaan')->assertDontSee('L-001');

    // Permintaan yang seluruh pemeriksaannya dihapus dibatalkan.
    $this->put("/pemeriksaan/{$k->id}", [...$dasar, 'lab_order' => [['kode' => 'GDS', 'nama' => 'x', 'permintaan' => '1'], ['kode' => 'ASM', 'nama' => 'x', 'permintaan' => '1']]])->assertSessionHasNoErrors();
    expect(Kunjungan::where('lab_permintaan', 2)->first()->tahap)->toBe(TahapKunjungan::Batal);

    $this->get("/pemeriksaan/{$k->id}")->assertOk();
});

test('simpan otomatis ikut menyimpan order lab dan langsung membuat kunjungan lab', function () {
    daftarkan(pasienBaru());
    $k = Kunjungan::firstOrFail();
    $k->update(['tahap' => TahapKunjungan::Menunggu]);
    LabTindakan::create(['kode' => 'GDS', 'nama' => 'Gula Darah Sewaktu', 'kelompok' => 'Kimia Klinik', 'tarif' => 0]);
    LabTindakan::create(['kode' => 'ASM', 'nama' => 'Asam Urat', 'kelompok' => 'Kimia Klinik', 'tarif' => 0]);

    $r = $this->putJson("/pemeriksaan/{$k->id}/daftar", ['diagnosa' => [], 'tindakan' => [], 'resep' => [], 'lab_order' => [
        ['kode' => 'GDS', 'nama' => 'x', 'permintaan' => 'baru-1'], ['kode' => 'ASM', 'nama' => 'x', 'permintaan' => 'baru-1'],
    ]])->assertOk();
    expect($r->json('lab.0.permintaan'))->toBe(1)->and($r->json('lab.0.dokter'))->not->toBe('')
        ->and(Kunjungan::where('lab_permintaan', 1)->count())->toBe(1);

    // Dikirim ulang dengan nomor dari server: tidak membuat permintaan baru. Tanpa lab_order: order tidak berubah.
    $this->putJson("/pemeriksaan/{$k->id}/daftar", ['diagnosa' => [], 'tindakan' => [], 'resep' => [], 'lab_order' => $r->json('lab')])->assertOk();
    $this->putJson("/pemeriksaan/{$k->id}/daftar", ['diagnosa' => [], 'tindakan' => [], 'resep' => []])->assertOk();
    expect(Kunjungan::whereNotNull('lab_permintaan')->count())->toBe(1)->and(Pemeriksaan::firstOrFail()->lab_order)->toHaveCount(2);
});

test('diagnosa pertama selalu primer dan sisanya sekunder, sesuai urutan masukan', function () {
    daftarkan(pasienBaru());
    $k = Kunjungan::firstOrFail();
    $k->update(['tahap' => TahapKunjungan::Menunggu]);
    DB::table('icd10')->insert([
        ['kode' => 'A01', 'nama_en' => 'Typhoid', 'nama_id' => 'Tifoid'],
        ['kode' => 'J00', 'nama_en' => 'Common cold', 'nama_id' => 'Selesma'],
        ['kode' => 'K02', 'nama_en' => 'Caries', 'nama_id' => 'Karies gigi'],
    ]);

    // Urutan masukan (bukan urutan kode di master) menentukan diagnosa primer.
    $this->putJson("/pemeriksaan/{$k->id}/daftar", ['diagnosa' => [['kode' => 'K02'], ['kode' => 'A01'], ['kode' => 'J00']]])->assertOk();
    $p = Pemeriksaan::firstOrFail();
    expect(collect($p->diagnosa)->map(fn ($d) => $d['kode'].':'.$d['jenis'])->all())->toBe(['K02:Primer', 'A01:Sekunder', 'J00:Sekunder']);

    // Diagnosa primer dihapus: yang berikutnya naik menjadi primer.
    $this->putJson("/pemeriksaan/{$k->id}/daftar", ['diagnosa' => [['kode' => 'A01'], ['kode' => 'J00']]])->assertOk();
    expect(collect($p->fresh()->diagnosa)->map(fn ($d) => $d['kode'].':'.$d['jenis'])->all())->toBe(['A01:Primer', 'J00:Sekunder']);
});

test('diagnosa, tindakan, dan resep tersimpan langsung saat ditambah atau dihapus', function () {
    daftarkan(pasienBaru());
    $k = Kunjungan::firstOrFail();
    $k->update(['tahap' => TahapKunjungan::Menunggu]);
    DB::table('icd10')->insert(['kode' => 'J00', 'nama_en' => 'Common cold', 'nama_id' => 'Selesma']);
    $obat = Obat::create(['kode' => 'OBT8', 'nama' => 'Amoxicillin', 'sediaan' => 'Kapsul', 'tipe' => 'Obat', 'satuan_besar' => 'Box', 'isi' => 100, 'satuan_kecil' => 'Kapsul', 'stok_minimum' => 10]);
    Tarif::create(['kode' => 'TM-2', 'nama' => 'Nebulizer', 'kategori' => 'Tindakan', 'sarana' => 20000, 'pelayanan' => 5000]);

    $this->putJson("/pemeriksaan/{$k->id}/daftar", ['diagnosa' => [['kode' => 'J00']], 'tindakan' => [['kode' => 'TM-2', 'qty' => 1]], 'resep' => [['obat_id' => $obat->id, 'qty' => 6, 'aturan' => '3x1']]])->assertOk();
    $p = Pemeriksaan::firstOrFail();
    expect($p->diagnosa)->toHaveCount(1)->and($p->tindakan[0]['tarif'])->toBe(25000)->and($p->resep[0]['qty'])->toBe(6)->and($k->fresh()->tahap)->toBe(TahapKunjungan::Diperiksa);
    $this->get("/pemeriksaan/{$k->id}")->assertOk()->assertSee('Selesma')->assertSee('Amoxicillin');

    // Aturan pakai baru menjadi referensi dan muncul sebagai pilihan.
    $this->putJson("/pemeriksaan/{$k->id}/daftar", ['resep' => [['obat_id' => $obat->id, 'qty' => 6, 'aturan' => 'Tiap 4 jam bila demam']]])->assertOk();
    expect(AturanPakai::pluck('nama')->all())->toContain('Tiap 4 jam bila demam');
    $this->get("/pemeriksaan/{$k->id}")->assertSee('Tiap 4 jam bila demam')->assertSee('3x1 sesudah makan');
    $this->putJson("/pemeriksaan/{$k->id}/daftar", ['resep' => [['obat_id' => $obat->id, 'qty' => 6, 'aturan' => 'tiap 4 jam bila demam']]])->assertOk();
    expect(AturanPakai::where('nama', 'like', 'tiap 4 jam%')->count())->toBe(1);

    $this->putJson("/pemeriksaan/{$k->id}/daftar", ['diagnosa' => [], 'tindakan' => [], 'resep' => []])->assertOk();
    expect($p->fresh())->diagnosa->toBe([])->tindakan->toBe([])->resep->toBe([]);
    $this->putJson("/pemeriksaan/{$k->id}/daftar", ['resep' => [['obat_id' => $obat->id, 'qty' => 6, 'aturan' => '']]])->assertStatus(422);

    $p->update(['terkunci' => true]);
    $this->putJson("/pemeriksaan/{$k->id}/daftar", ['diagnosa' => [['kode' => 'J00']]])->assertStatus(409);
});

test('satu registrasi bisa ke beberapa poli: TTV dan keluhan diisi sekali, antrean per poli', function () {
    $gigi = Poli::create(['nama' => 'Poli Gigi', 'awalan' => 'G', 'jenis' => 'Pelayanan', 'bpjs' => false]);
    $pasien = pasienBaru();

    daftarkan($pasien, ['keluhan' => 'demam dan sakit gigi', 'items' => [
        ['poli_id' => $this->poli->id],
        ['poli_id' => $gigi->id],
    ]])->assertSessionHasNoErrors();

    $r = Registrasi::firstOrFail();
    expect(Registrasi::count())->toBe(1)->and($r->no_registrasi)->toStartWith('REG-')->and($r->antrean)->toHaveCount(2)
        ->and($r->antrean->pluck('no_antrean')->all())->toBe(['A-001', 'G-001'])
        ->and($r->antrean->pluck('keluhan')->unique()->values()->all())->toBe(['demam dan sakit gigi']);

    $this->get('/pendaftaran/tiket/'.$r->id)->assertOk()->assertSee($r->no_registrasi)->assertSee('A-001')->assertSee('G-001');
    $this->get('/modul/pendaftaran?tab=1')->assertOk()->assertSee($r->no_registrasi);

    // Check-in dan panggilan asesmen berlaku untuk seluruh registrasi.
    $umum = $r->antrean->firstWhere('poli_id', $this->poli->id);
    $this->post("/antrean/{$umum->id}/tahap", ['tahap' => 'asesmen'])->assertSessionHas('status');
    expect(Kunjungan::pluck('tahap')->unique()->all())->toBe([TahapKunjungan::Asesmen]);

    // TTV disimpan satu kali di registrasi dan memajukan kedua antrean poli.
    $ttv = ['keluhan' => 'demam dan sakit gigi', 'suhu' => '36.8', 'kesadaran' => 'Compos mentis', 'tinggi_badan' => '160', 'berat_badan' => '55', 'sistole' => '110', 'diastole' => '70', 'respiratory_rate' => '20', 'heart_rate' => '80'];
    $this->put("/antrean/{$umum->id}/asesmen", $ttv)->assertSessionHasNoErrors();
    expect(Asesmen::count())->toBe(1)->and(Kunjungan::pluck('tahap')->unique()->all())->toBe([TahapKunjungan::Menunggu]);

    // Pemeriksaan, keluhan, dan status pulang berjalan sendiri-sendiri per poli.
    $gg = $r->antrean->firstWhere('poli_id', $gigi->id);
    $dokter = Nakes::create(['nama' => 'drg. Pulang', 'profesi' => 'Dokter Gigi']);
    $this->get("/pemeriksaan/{$gg->id}")->assertOk()->assertSee('sakit gigi')->assertSee($r->no_registrasi)->assertSee('36.8');
    DB::table('icd10')->insert(['kode' => 'K02', 'nama_en' => 'Caries', 'nama_id' => 'Karies gigi']);
    $this->put("/pemeriksaan/{$gg->id}", ['keluhan_utama' => 'sakit gigi geraham', 'diagnosa' => [['kode' => 'K02']], 'aksi' => 'selesai', 'status_pulang' => 'Berobat Jalan',
        'pemberi_layanan_id' => $dokter->id, 'prognosa' => 'Bonam (Baik)', 'pulang_tgl' => now()->toDateString(), 'pulang_jam' => '10:00', ...$ttv])->assertSessionHasNoErrors();

    // Penjamin Umum tanpa tagihan (tidak ada tindakan berbayar) tidak perlu ke kasir.
    expect($gg->fresh()->tahap)->toBe(TahapKunjungan::Selesai)->and($umum->fresh()->tahap)->toBe(TahapKunjungan::Menunggu)
        ->and(Pemeriksaan::count())->toBe(1)->and(Pemeriksaan::first()->kunjungan_id)->toBe($gg->id);
});
