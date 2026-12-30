<?php

use App\Bpjs\BpjsClient;
use App\Bpjs\Pcare\Payload;
use App\Bpjs\Pcare\Pemetaan;
use App\Bpjs\Pcare\PengirimPcare;
use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Jobs\KirimPcareJob;
use App\Models\Asesmen;
use App\Models\BpjsPengiriman;
use App\Models\Integrasi;
use App\Models\Kunjungan;
use App\Models\Nakes;
use App\Models\NakesJadwal;
use App\Models\Obat;
use App\Models\Pasien;
use App\Models\Pemeriksaan;
use App\Models\Poli;
use App\Models\Registrasi;
use App\Models\Tarif;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->admin = User::factory()->create(['peran' => Peran::Admin]);
    Context::add('puskesmas_id', $this->admin->puskesmas_id);
    $this->actingAs($this->admin)->withSession(['masuk_pada' => now()->timestamp]);
});

function aktifkanBpjs(): void
{
    Integrasi::updateOrCreate(['jenis' => 'bpjs'], [
        'pengaturan' => ['status' => 'Aktif', 'environment' => 'Development', 'kode_ppk' => '0499B001', 'mjkn_username' => 'mjkn-uji'],
        'rahasia' => [...array_fill_keys(array_keys(Integrasi::SPEC['bpjs']['rahasia']), 'rahasia-uji'), 'mjkn_password' => 'sandi-mjkn'],
    ]);
}

/** Kunjungan BPJS selesai lengkap: asesmen, pemeriksaan terkunci, satu tindakan, satu obat. */
function kunjunganBpjs(array $ubah = [], string $tahap = 'selesai'): Kunjungan
{
    $poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sakit', 'bpjs' => '001']);
    $dokter = Nakes::create(['nama' => 'dr. Budi', 'profesi' => 'Dokter', 'str' => 'STR-1', 'str_exp' => '2030-01-01', 'kode_bpjs' => '12345', 'poli_id' => $poli->id]);
    NakesJadwal::create(['nakes_id' => $dokter->id, 'poli_id' => $poli->id, 'hari' => today()->dayOfWeekIso, 'mulai' => '00:00', 'selesai' => '23:59', 'kuota' => 5]);
    $pasien = Pasien::create(['no_rm' => 'RM-1', 'nik' => '3201010101900001', 'no_bpjs' => '0001234567890', 'nama' => 'Siti', 'jk' => 'P', 'tgl_lahir' => '1990-01-01', 'telepon' => '081211112222', 'jaminan' => 'BPJS']);
    $obat = Obat::create(['kode' => 'OBT00001', 'nama' => 'Paracetamol', 'sediaan' => 'Tablet', 'tipe' => 'Obat', 'satuan_besar' => 'Box', 'isi' => 10, 'satuan_kecil' => 'Tablet', 'stok_minimum' => 0]);
    Tarif::create(['kode' => 'ABCDE', 'nama' => 'Konsultasi', 'kategori' => 'Tindakan', 'sarana' => 10000, 'pelayanan' => 5000]);

    $registrasi = Registrasi::create(['pasien_id' => $pasien->id, 'tanggal' => today()->toDateString(), 'no_registrasi' => 'REG-1', 'jaminan' => 'BPJS', 'pj_nama' => 'Siti', 'pj_hubungan' => 'Pasien Sendiri']);
    Asesmen::create(['registrasi_id' => $registrasi->id, 'pasien_id' => $pasien->id, 'suhu' => 36.7, 'kesadaran' => 'Compos mentis', 'tinggi_badan' => 160, 'berat_badan' => 55, 'sistole' => 120, 'diastole' => 80, 'respiratory_rate' => 20, 'heart_rate' => 82]);
    $k = Kunjungan::create([...[
        'registrasi_id' => $registrasi->id, 'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'nakes_id' => $dokter->id, 'tanggal' => today()->toDateString(),
        'no_antrean' => 'A-001', 'jaminan' => 'BPJS', 'pj_nama' => 'Siti', 'pj_hubungan' => 'Pasien Sendiri', 'keluhan' => 'Demam 2 hari', 'tahap' => $tahap,
    ], ...$ubah]);
    Pemeriksaan::create([
        'kunjungan_id' => $k->id, 'pasien_id' => $pasien->id, 'keluhan_utama' => 'Demam 2 hari',
        'diagnosa' => [['kode' => 'J06.9', 'nama' => 'ISPA', 'jenis' => 'Primer']],
        'tindakan' => [['kode' => 'ABCDE', 'nama' => 'Konsultasi', 'tarif' => 15000, 'qty' => 1]],
        'resep' => [['obat_id' => $obat->id, 'kode' => 'OBT00001', 'nama' => 'Paracetamol', 'qty' => 10, 'aturan' => '3 x 1']],
        'lab_order' => [], 'terkunci' => true, 'status_pulang' => 'Berobat Jalan', 'pemberi_layanan_id' => $dokter->id,
        'prognosa' => Pemeriksaan::PROGNOSA[1], 'pulang_at' => now(),
    ]);

    return $k->fresh();
}

/** @param array<int, array{0: string, 1: array}> $dikirim */
function fakePcare(array &$dikirim, array $tolak = []): void
{
    Http::fake(function (Request $r) use (&$dikirim, $tolak) {
        $path = parse_url($r->url(), PHP_URL_PATH);
        $kunci = $r->method().' '.preg_replace('#^/[^/]+/#', '', $path);
        $dikirim[] = [$kunci, json_decode($r->body(), true) ?? []];

        if (isset($tolak[$kunci])) {
            return $tolak[$kunci] instanceof Closure ? $tolak[$kunci]() : Http::response($tolak[$kunci]);
        }

        return match (true) {
            str_starts_with($kunci, 'GET peserta/') => Http::response(['metaData' => ['code' => 200, 'message' => 'OK'], 'response' => ['aktif' => true, 'kdProviderPst' => ['kdProvider' => '0499B001', 'nmProvider' => 'PKM Uji'], 'pstProl' => 'HT', 'pstPrb' => null, 'nama' => 'Siti', 'sex' => 'P', 'tglLahir' => '01-01-1990', 'noHP' => '0812']]),
            $kunci === 'POST antrean/add' => Http::response(['metadata' => ['code' => 200, 'message' => 'Ok']]),
            $kunci === 'POST pendaftaran' => Http::response(['metaData' => ['code' => 201, 'message' => 'CREATED'], 'response' => ['field' => 'noUrut', 'message' => '7']], 201),
            $kunci === 'POST kunjungan/v1' => Http::response(['metaData' => ['code' => 201, 'message' => 'CREATED'], 'response' => ['field' => 'noKunjungan', 'message' => 'K0001']], 201),
            $kunci === 'POST tindakan' => Http::response(['metaData' => ['code' => 201, 'message' => 'CREATED'], 'response' => [['field' => 'kdTindakanSK', 'message' => 'T1']]], 201),
            $kunci === 'POST obat/kunjungan' => Http::response(['metaData' => ['code' => 201, 'message' => 'CREATED'], 'response' => [['field' => 'kdObatSK', 'message' => 'O1']]], 201),
            $kunci === 'POST MCU' => Http::response(['metaData' => ['code' => 201, 'message' => 'CREATED'], 'response' => ['message' => 'M1']], 201),
            default => Http::response(['metaData' => ['code' => 404, 'message' => 'tidak ada']], 404),
        };
    });
}

test('kunjungan BPJS dikirim berurutan dengan payload sesuai PCare dan idempoten saat diulang', function () {
    aktifkanBpjs();
    $k = kunjunganBpjs();
    $dikirim = [];
    fakePcare($dikirim);

    $pengirim = new PengirimPcare(BpjsClient::buat());
    $hasil = $pengirim->kirim($k);

    expect(array_column($dikirim, 0))->toBe(['POST antrean/add', 'GET peserta/0001234567890', 'POST pendaftaran', 'POST kunjungan/v1', 'POST tindakan', 'POST obat/kunjungan', 'POST MCU'])
        ->and($hasil)->toBe(['terkirim' => 7, 'gagal' => 0, 'dilewati' => 0])
        ->and($pengirim->perluUlang)->toBeFalse();

    $payload = collect($dikirim)->mapWithKeys(fn ($d) => [$d[0] => $d[1]]);
    expect($payload['POST pendaftaran'])->toMatchArray(['kdProviderPeserta' => '0499B001', 'noKartu' => '0001234567890', 'kdPoli' => '001', 'kunjSakit' => true, 'sistole' => 120, 'beratBadan' => 55, 'kdTkp' => '10'])
        ->and($payload['POST kunjungan/v1'])->toMatchArray(['noKunjungan' => null, 'kdDokter' => '12345', 'kdDiag1' => 'J06.9', 'kdStatusPulang' => '3', 'kdSadar' => '01', 'kdPrognosa' => '02', 'terapiObat' => 'Paracetamol', 'alergiMakan' => '00'])
        ->and($payload['POST tindakan'])->toMatchArray(['noKunjungan' => 'K0001', 'kdTindakan' => 'ABCDE', 'biaya' => 15000])
        ->and($payload['POST obat/kunjungan'])->toMatchArray(['kdObat' => 'OBT00001', 'signa1' => 3, 'signa2' => 1, 'jmlObat' => 10])
        ->and($payload['POST antrean/add'])->toMatchArray(['kodedokter' => '12345', 'nomorantrean' => 'A-001', 'angkaantrean' => 1, 'kodepoli' => '001'])
        ->and($payload['POST MCU'])->toMatchArray(['noKunjungan' => 'K0001', 'tekananDarahSistole' => 120]);

    $k->refresh();
    expect($k->no_urut_bpjs)->toBe('7')->and($k->no_kunjungan_bpjs)->toBe('K0001')->and($k->kd_provider)->toBe('0499B001');

    $dikirim = [];
    (new PengirimPcare(BpjsClient::buat()))->kirim($k);
    expect($dikirim)->toBe([]); // semua langkah sudah terkirim: tidak ada panggilan ke BPJS
});

test('pendaftaran yang sudah dientri (412) dipulihkan nomor urutnya tanpa kirim ganda', function () {
    aktifkanBpjs();
    $k = kunjunganBpjs();
    $dikirim = [];
    fakePcare($dikirim, [
        'POST pendaftaran' => fn () => Http::response(['metaData' => ['code' => 412, 'message' => 'PRECONDITION_FAILED'], 'response' => [['field' => 'noKartu', 'message' => 'Sudah dientri']]], 412),
        'GET pendaftaran/tglDaftar/'.today()->format('d-m-Y').'/0/10' => ['metaData' => ['code' => 200, 'message' => 'OK'], 'response' => ['count' => 1, 'list' => [['noUrut' => '3', 'peserta' => ['noKartu' => '0001234567890'], 'poli' => ['kdPoli' => '001']]]]],
    ]);

    (new PengirimPcare(BpjsClient::buat()))->kirim($k);

    expect($k->fresh()->no_urut_bpjs)->toBe('3')->and($k->fresh()->no_kunjungan_bpjs)->toBe('K0001');
});

test('BPJS tidak terjangkau menghentikan proses, ditandai perlu diulang, dan tidak menandai terkirim', function () {
    aktifkanBpjs();
    $k = kunjunganBpjs();
    $dikirim = [];
    fakePcare($dikirim, ['POST pendaftaran' => fn () => Http::response('<html>gateway</html>', 502)]);

    $pengirim = new PengirimPcare(BpjsClient::buat());
    $pengirim->kirim($k);

    expect($pengirim->perluUlang)->toBeTrue()
        ->and(BpjsPengiriman::where('tahap', 'pendaftaran')->value('status'))->toBe('gagal')
        ->and(array_column($dikirim, 0))->not->toContain('POST kunjungan/v1');

    expect(fn () => (new KirimPcareJob($k->puskesmas_id, $k->id))->handle())->toThrow(RuntimeException::class);
});

test('kesalahan data (412 validasi) dicatat dengan rincian dan tidak diulang otomatis', function () {
    aktifkanBpjs();
    $k = kunjunganBpjs();
    $dikirim = [];
    fakePcare($dikirim, ['POST kunjungan/v1' => fn () => Http::response(['metaData' => ['code' => 412, 'message' => 'PRECONDITION_FAILED'], 'response' => [['field' => 'kdDokter', 'message' => 'Tidak sesuai dengan referensi sistem.']]], 412)]);

    $pengirim = new PengirimPcare(BpjsClient::buat());
    $pengirim->kirim($k);

    $baris = BpjsPengiriman::where('tahap', 'kunjungan')->first();
    expect($baris->status)->toBe('gagal')->and($baris->pesan_galat)->toContain('kdDokter: Tidak sesuai dengan referensi sistem.')
        ->and($pengirim->perluUlang)->toBeFalse()
        ->and(array_column($dikirim, 0))->not->toContain('POST tindakan');
});

test('dokter tanpa kode BPJS membuat kunjungan gagal dengan pesan jelas, bukan kirim data kosong', function () {
    aktifkanBpjs();
    $k = kunjunganBpjs();
    Nakes::query()->update(['kode_bpjs' => null]);
    $dikirim = [];
    fakePcare($dikirim);

    (new PengirimPcare(BpjsClient::buat()))->kirim($k->fresh());

    expect(BpjsPengiriman::where('tahap', 'kunjungan')->value('pesan_galat'))->toContain('Kode BPJS dokter')
        ->and(array_column($dikirim, 0))->not->toContain('POST kunjungan/v1');
});

test('rujuk vertikal tanpa faskes tujuan tidak dikirim; dengan faskes tujuan memuat rujukLanjut', function () {
    aktifkanBpjs();
    $k = kunjunganBpjs();
    Pemeriksaan::query()->update(['status_pulang' => 'Rujuk Vertikal']);
    $dikirim = [];
    fakePcare($dikirim);

    (new PengirimPcare(BpjsClient::buat()))->kirim($k->fresh());
    expect(BpjsPengiriman::where('tahap', 'kunjungan')->value('pesan_galat'))->toContain('rujukan vertikal');

    Pemeriksaan::query()->update(['rujukan_pcare' => ['kdppk' => '1234R001', 'tglEstRujuk' => today()->toDateString(), 'kdTacc' => -1, 'kdSubSpesialis' => '3']]);
    (new PengirimPcare(BpjsClient::buat()))->kirim($k->fresh());

    $kirim = collect($dikirim)->last(fn ($d) => $d[0] === 'POST kunjungan/v1')[1];
    expect($kirim['kdStatusPulang'])->toBe('4')->and($kirim['rujukLanjut']['kdppk'])->toBe('1234R001')
        ->and($kirim['rujukLanjut']['subSpesialis']['kdSubSpesialis1'])->toBe('3');
});

test('kunjungan umum, batal, dan order lab tidak dikirim ke BPJS', function () {
    aktifkanBpjs();
    $umum = kunjunganBpjs(['jaminan' => 'Umum']);

    expect(PengirimPcare::layak($umum))->toBeFalse();

    $umum->update(['jaminan' => 'BPJS', 'tahap' => TahapKunjungan::Batal]);
    expect(PengirimPcare::layak($umum->fresh()))->toBeFalse();

    $umum->update(['tahap' => TahapKunjungan::Selesai, 'lab_permintaan' => 1]);
    expect(PengirimPcare::layak($umum->fresh()))->toBeFalse();
});

test('antrean online hanya mengirim antrean FKTP, pendaftaran menunggu check-in dan asesmen', function () {
    aktifkanBpjs();
    $k = kunjunganBpjs(['tahap' => 'online', 'jenis_daftar' => 'Mobile JKN']);
    $dikirim = [];
    fakePcare($dikirim);

    (new PengirimPcare(BpjsClient::buat()))->kirim($k);

    expect(array_column($dikirim, 0))->toBe(['POST antrean/add']);
});

test('panggil dan batal diteruskan ke BPJS hanya bila antrean sudah dikenal BPJS', function () {
    aktifkanBpjs();
    $k = kunjunganBpjs();
    $dikirim = [];
    fakePcare($dikirim);
    $pengirim = new PengirimPcare(BpjsClient::buat());

    $pengirim->statusAntrean($k, 'panggil');
    expect($dikirim)->toBe([]);

    $pengirim->kirim($k);
    $dikirim = [];
    Http::fake(['*' => Http::response(['metadata' => ['code' => 200, 'message' => 'Ok']])]);
    $pengirim->statusAntrean($k, 'panggil');
    $pengirim->statusAntrean($k, 'panggil');
    $pengirim->statusAntrean($k, 'tidak_hadir');

    expect(BpjsPengiriman::where('tahap', 'panggil')->count())->toBe(2)
        ->and(BpjsPengiriman::where(['tahap' => 'panggil', 'sub_kunci' => 'tidak_hadir'])->exists())->toBeTrue();
});

test('pemicu alur: job dijadwalkan hanya untuk kunjungan BPJS saat bridging aktif', function () {
    Queue::fake();
    $k = kunjunganBpjs();

    KirimPcareJob::jadwalkan($k);
    Queue::assertNothingPushed();

    aktifkanBpjs();
    KirimPcareJob::jadwalkan($k);
    Queue::assertPushed(KirimPcareJob::class, 1);

    KirimPcareJob::jadwalkan($k->setAttribute('jaminan', 'Umum'));
    Queue::assertPushed(KirimPcareJob::class, 1);
});

test('pemetaan kode PCare: status pulang, kesadaran, prognosa, signa, dan teks', function () {
    expect(Pemetaan::statusPulang('Berobat Jalan'))->toBe('3')
        ->and(Pemetaan::statusPulang('Berobat Jalan', '20'))->toBe('0')
        ->and(Pemetaan::statusPulang('Rujuk Vertikal'))->toBe('4')
        ->and(Pemetaan::statusPulang('Rujuk Horizontal'))->toBe('6')
        ->and(Pemetaan::statusPulang('Meninggal'))->toBe('1')
        ->and(Pemetaan::statusPulang('Rujuk Atas Permintaan (APS)'))->toBe('A')
        ->and(Pemetaan::kesadaran('Sopor'))->toBe('03')
        ->and(Pemetaan::prognosa(Pemeriksaan::PROGNOSA[5]))->toBe('06')
        ->and(Pemetaan::signa('2 x 1'))->toBe([2, 1])
        ->and(Pemetaan::signa('sesudah makan'))->toBe([1, 1])
        ->and(Pemetaan::teks("Demam\n tinggi", 15))->toBe('Demam tinggi---')
        ->and(Payload::tanggal('2026-12-18'))->toBe('18-12-2026');
});

test('halaman monitoring menampilkan log, filter status, dan kirim ulang per kunjungan', function () {
    aktifkanBpjs();
    $k = kunjunganBpjs();
    $dikirim = [];
    $rusak = true;
    fakePcare($dikirim, ['POST kunjungan/v1' => function () use (&$rusak) {
        return $rusak
            ? Http::response(['metaData' => ['code' => 412, 'message' => 'PRECONDITION_FAILED'], 'response' => [['field' => 'kdDokter', 'message' => 'Tidak sesuai']]], 412)
            : Http::response(['metaData' => ['code' => 201, 'message' => 'CREATED'], 'response' => ['message' => 'K0001']], 201);
    }]);
    (new PengirimPcare(BpjsClient::buat()))->kirim($k);

    $this->get('/konfigurasi/bpjs-monitoring')->assertOk()->assertSee('kdDokter: Tidak sesuai')->assertSee('A-001');
    $this->get('/konfigurasi/bpjs-monitoring?status=terkirim')->assertOk()->assertDontSee('kdDokter: Tidak sesuai');

    $rusak = false;
    $this->post("/konfigurasi/bpjs-monitoring/kunjungan/{$k->id}")->assertRedirect()->assertSessionHas('status');
    expect($k->fresh()->no_kunjungan_bpjs)->toBe('K0001');
});

test('pengaturan BPJS menyimpan username Mobile JKN, password terenkripsi, dan password boleh kosong saat Aktif', function () {
    $this->put('/konfigurasi/bpjs', [
        'status' => 'Aktif', 'environment' => 'Development', 'kode_ppk' => '0499B001', 'mjkn_username' => 'akun-mjkn',
        'rahasia' => array_diff_key(array_fill_keys(array_keys(Integrasi::SPEC['bpjs']['rahasia']), 'rahasia-uji'), ['mjkn_password' => 1]),
    ])->assertSessionHasNoErrors();

    $integrasi = Integrasi::untuk('bpjs');
    expect($integrasi->pengaturan['mjkn_username'])->toBe('akun-mjkn')->and($integrasi->rahasia)->not->toHaveKey('mjkn_password');

    $this->put('/konfigurasi/bpjs', ['status' => 'Aktif', 'environment' => 'Development', 'kode_ppk' => '0499B001', 'mjkn_username' => 'akun-mjkn', 'rahasia' => ['mjkn_password' => 'rahasia-baru']])->assertSessionHasNoErrors();
    expect(DB::table('integrasi')->value('rahasia'))->not->toContain('rahasia-baru');
    $this->get('/konfigurasi/bpjs')->assertOk()->assertSee('Username Mobile JKN')->assertDontSee('rahasia-baru');
});

test('referensi rujukan vertikal: spesialis, subspesialis (204 jadi kosong), dan faskes rujukan terurut jarak', function () {
    aktifkanBpjs();
    $dikirim = [];
    $tgl = today()->addDay();
    $respons = fn (array $list) => fn () => Http::response(['metaData' => ['code' => 200, 'message' => 'OK'], 'response' => ['count' => count($list), 'list' => $list]]);
    fakePcare($dikirim, [
        'GET spesialis' => $respons([['kdSpesialis' => 'BED', 'nmSpesialis' => 'Bedah'], ['kdSpesialis' => 'ANA', 'nmSpesialis' => 'Anak']]),
        'GET spesialis/BED/subspesialis' => fn () => Http::response('', 204),
        'GET spesialis/ANA/subspesialis' => $respons([['kdSubSpesialis' => '26', 'nmSubSpesialis' => 'Anak', 'kdPoliRujuk' => 'ANA']]),
        'GET spesialis/rujuk/subspesialis/26/sarana/0/tglEstRujuk/'.$tgl->format('d-m-Y') => $respons([
            ['kdppk' => '0002R002', 'nmppk' => 'RS Jauh', 'alamatPpk' => 'Jl. B', 'telpPpk' => '1', 'kelas' => 'C', 'nmkc' => 'KOTA B', 'distance' => '48780.7', 'jadwal' => 'Senin : 08:00 - 12:00', 'jmlRujuk' => '14', 'kapasitas' => '25', 'persentase' => '56'],
            ['kdppk' => '0001R001', 'nmppk' => 'RS Dekat', 'alamatPpk' => 'Jl. A', 'telpPpk' => '2', 'kelas' => 'B', 'nmkc' => 'KOTA A', 'distance' => '1500', 'jadwal' => '', 'jmlRujuk' => '0', 'kapasitas' => '0', 'persentase' => '0'],
        ]),
    ]);

    $this->getJson('/pemeriksaan/rujukan/spesialis')->assertOk()->assertExactJson([['kode' => 'ANA', 'nama' => 'Anak'], ['kode' => 'BED', 'nama' => 'Bedah']]);
    $this->getJson('/pemeriksaan/rujukan/spesialis/BED/subspesialis')->assertOk()->assertExactJson([]);
    $this->getJson('/pemeriksaan/rujukan/spesialis/ANA/subspesialis')->assertOk()->assertJsonPath('0.kode', '26');

    $faskes = $this->getJson('/pemeriksaan/rujukan/faskes?subspesialis=26&tgl='.$tgl->toDateString())->assertOk();
    expect(array_column($faskes->json(), 'kdppk'))->toBe(['0001R001', '0002R002'])
        ->and($faskes->json('0.jarak_km'))->toBe(1.5)->and($faskes->json('1.persentase'))->toBe(56);

    $this->getJson('/pemeriksaan/rujukan/faskes?subspesialis=abc&tgl='.$tgl->toDateString())->assertStatus(422);
    $this->getJson('/pemeriksaan/rujukan/faskes?subspesialis=26&tgl='.today()->subDay()->toDateString())->assertStatus(422);
});

test('referensi rujukan: galat BPJS dan bridging nonaktif dijawab 422 dengan pesan', function () {
    $this->getJson('/pemeriksaan/rujukan/spesialis')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'BPJS'));

    aktifkanBpjs();
    $dikirim = [];
    fakePcare($dikirim, ['GET spesialis' => fn () => Http::response(['metaData' => ['code' => 401, 'message' => 'Unauthorized']], 401)]);
    $this->getJson('/pemeriksaan/rujukan/spesialis')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, '401'));
});

test('rujuk vertikal: faskes wajib saat selesai, tersimpan sebagai rujukan_pcare, dan dikosongkan bila status berubah', function () {
    $k = kunjunganBpjs(['tahap' => 'diperiksa']);
    Pemeriksaan::query()->update(['terkunci' => false, 'status_pulang' => null]);
    $dokter = Nakes::firstOrFail();
    $isi = [
        'keluhan_utama' => 'nyeri berkepanjangan', 'diagnosa' => [['kode' => 'J06.9']], 'status_pulang' => 'Rujuk Vertikal',
        'pemberi_layanan_id' => $dokter->id, 'prognosa' => Pemeriksaan::PROGNOSA[0], 'pulang_tgl' => now()->toDateString(), 'pulang_jam' => '14:20', 'rencana_kontrol' => 0,
        'suhu' => '37.2', 'kesadaran' => 'Compos mentis', 'tinggi_badan' => '160', 'berat_badan' => '55', 'sistole' => '110', 'diastole' => '70', 'respiratory_rate' => '20', 'heart_rate' => '80',
    ];
    DB::table('icd10')->insert(['kode' => 'J06.9', 'nama_en' => 'URI', 'nama_id' => 'ISPA']);

    // Draft boleh belum memilih faskes; selesai wajib.
    $this->put("/pemeriksaan/{$k->id}", [...$isi, 'aksi' => 'draft'])->assertSessionHasNoErrors();
    expect(Pemeriksaan::firstOrFail()->rujukan_pcare)->toBeNull();
    $this->put("/pemeriksaan/{$k->id}", [...$isi, 'aksi' => 'selesai'])->assertSessionHasErrors(['rujukan.kdppk', 'rujukan.kdSubSpesialis', 'rujukan.tglEstRujuk']);

    $rujukan = ['kdppk' => '0001R001', 'nmppk' => 'RS Dekat', 'tglEstRujuk' => today()->addDay()->toDateString(), 'kdSpesialis' => 'ANA', 'nmSpesialis' => 'Anak', 'kdSubSpesialis' => '26', 'nmSubSpesialis' => 'Anak', 'kdSarana' => '0', 'nmSarana' => ''];
    $this->put("/pemeriksaan/{$k->id}", [...$isi, 'rujukan' => $rujukan, 'aksi' => 'selesai'])->assertSessionHasNoErrors();
    $p = Pemeriksaan::firstOrFail();
    expect($p->rujukan_pcare)->toMatchArray(['jenis' => 'spesialis', 'kdppk' => '0001R001', 'kdSubSpesialis' => '26', 'nmppk' => 'RS Dekat'])
        ->and($p->rujukan_pcare)->not->toHaveKey('kdSarana')
        ->and(Payload::kunjungan($k->fresh(), $p)['rujukLanjut']['kdppk'])->toBe('0001R001');

    // Format kode sarana/subspesialis yang tidak wajar ditolak. Pemeriksaan dibuka lagi agar bisa diubah.
    Pemeriksaan::query()->update(['terkunci' => false]);
    Kunjungan::query()->update(['tahap' => 'diperiksa']);
    $this->put("/pemeriksaan/{$k->id}", [...$isi, 'rujukan' => [...$rujukan, 'kdSubSpesialis' => '1; DROP'], 'aksi' => 'draft'])->assertSessionHasErrors('rujukan.kdSubSpesialis');

    // Status diganti bukan rujuk vertikal: tujuan rujukan dibuang.
    $this->put("/pemeriksaan/{$k->id}", [...$isi, 'status_pulang' => 'Berobat Jalan', 'rujukan' => $rujukan, 'aksi' => 'draft'])->assertSessionHasNoErrors()->assertSessionMissing('galat');
    expect(Pemeriksaan::firstOrFail()->rujukan_pcare)->toBeNull();
});

test('tab Selesai Pelayanan menampilkan kolom Status Pulang, tab lain tidak', function () {
    kunjunganBpjs();

    $this->get('/modul/antrean?tab=6')->assertOk()->assertSee('Status Pulang')->assertSee('Berobat Jalan');
    $this->get('/modul/antrean?tab=3')->assertOk()->assertDontSee('Status Pulang');
    $this->get('/modul/pendaftaran?tab=6')->assertOk()->assertSee('Status Pulang');
});

test('surat rujukan: hanya untuk status pulang rujuk, memuat faskes tujuan, dan ada tautannya di daftar & form', function () {
    $k = kunjunganBpjs();
    $url = "/pemeriksaan/{$k->id}/surat-rujukan";

    // Berobat jalan: tidak ada surat.
    $this->get($url)->assertRedirect("/pemeriksaan/{$k->id}")->assertSessionHas('galat');
    $this->get('/modul/antrean?tab=6')->assertDontSee('Cetak Surat Rujukan');

    Pemeriksaan::query()->update(['status_pulang' => 'Rujuk Vertikal', 'rujukan_pcare' => ['jenis' => 'spesialis', 'kdppk' => '0101R002', 'nmppk' => 'RS TENGKU FAKINAH', 'tglEstRujuk' => today()->toDateString(), 'nmSpesialis' => 'ANAK', 'nmSubSpesialis' => 'Anak', 'kdSubSpesialis' => '26']]);
    $this->get($url)->assertOk()->assertSee('Surat Rujukan')->assertSee('RS TENGKU FAKINAH')->assertSee('Kepada Yth. TS Dokter')->assertSee('Siti')->assertSee('J06.9');
    $this->get('/modul/antrean?tab=6')->assertSee('Cetak Surat Rujukan')->assertSee($url);
    $this->get("/pemeriksaan/{$k->id}")->assertOk()->assertSee('Cetak Surat Rujukan');

    // Horizontal: tujuan tidak tersimpan, surat memakai garis isian.
    Pemeriksaan::query()->update(['status_pulang' => 'Rujuk Horizontal', 'rujukan_pcare' => null]);
    $this->get($url)->assertOk()->assertSee('Horizontal');
});

test('kunjungan tanpa dokter memakai dokter yang berjadwal untuk antrean BPJS', function () {
    aktifkanBpjs();
    $k = kunjunganBpjs(['nakes_id' => null], 'terdaftar');

    expect(Payload::antrean($k->load('pasien', 'poli'), null))->toMatchArray(['kodedokter' => '12345', 'namadokter' => 'dr. Budi', 'jampraktek' => '00:00-23:59']);
});
