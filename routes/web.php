<?php

use App\Enums\Modul;
use App\Http\Controllers\Antrean\AnjunganController;
use App\Http\Controllers\Antrean\LayarController;
use App\Http\Controllers\AuditTrailController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LupaPasswordController;
use App\Http\Controllers\Farmasi\MutasiController;
use App\Http\Controllers\Farmasi\OpnameController;
use App\Http\Controllers\Farmasi\PenerimaanController;
use App\Http\Controllers\Farmasi\ResepController;
use App\Http\Controllers\Farmasi\StokObatController;
use App\Http\Controllers\Kasir\PembayaranController;
use App\Http\Controllers\Kasir\TutupKasirController;
use App\Http\Controllers\Lab\LabPermintaanController;
use App\Http\Controllers\Lab\LabTindakanController;
use App\Http\Controllers\Laporan\LaporanController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\Master\BpjsController;
use App\Http\Controllers\Master\BpjsMonitoringController;
use App\Http\Controllers\Master\DokumenController;
use App\Http\Controllers\Master\GudangController;
use App\Http\Controllers\Master\IntegrasiController;
use App\Http\Controllers\Master\JadwalController;
use App\Http\Controllers\Master\NakesController;
use App\Http\Controllers\Master\ObatController;
use App\Http\Controllers\Master\PenggunaController;
use App\Http\Controllers\Master\PoliController;
use App\Http\Controllers\Master\PuskesmasController;
use App\Http\Controllers\Master\SatuSehatController;
use App\Http\Controllers\Master\TarifController;
use App\Http\Controllers\Pendaftaran\AsesmenController;
use App\Http\Controllers\Pendaftaran\IcareController;
use App\Http\Controllers\Pendaftaran\KunjunganController;
use App\Http\Controllers\Pendaftaran\PasienCekController;
use App\Http\Controllers\Pendaftaran\PasienController;
use App\Http\Controllers\Pendaftaran\PasienExcelController;
use App\Http\Controllers\Pendaftaran\PemeriksaanController;
use App\Http\Controllers\Pendaftaran\RujukanPcareController;
use App\Http\Controllers\Pendaftaran\SuratController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\ProfilDokterController;
use App\Http\Middleware\TautanAnjungan;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::get('login/captcha', [LoginController::class, 'captcha'])->name('login.captcha')->middleware('throttle:60,1');
    // Batas per IP; batas per akun ada di LoginController.
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:30,1');
    Route::get('lupa-password', [LupaPasswordController::class, 'create'])->name('lupa-password');
    Route::post('lupa-password', [LupaPasswordController::class, 'store'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
    Route::view('/', 'beranda')->name('beranda');
    Route::get('profil', [ProfilController::class, 'edit'])->name('profil');
    Route::put('profil', [ProfilController::class, 'update'])->middleware('throttle:10,1')->name('profil.update');
    Route::prefix('profil-dokter')->middleware('can:profil-dokter')->controller(ProfilDokterController::class)->group(function () {
        Route::get('/', 'edit')->name('profil-dokter');
        Route::put('/', 'update')->name('profil-dokter.update');
        Route::post('sandi', 'sandi')->middleware('throttle:10,1,sandi-dokter')->name('profil-dokter.sandi');
    });
    Route::get('log', LogController::class)->middleware('modul:log')->name('log');
    Route::get('audit-trail', AuditTrailController::class)->middleware('modul:log')->name('audit');

    // Halaman sementara. Ganti satu per satu saat modulnya dibuat.
    foreach (Modul::cases() as $modul) {
        if (! in_array($modul, [Modul::Log, Modul::Konfigurasi, Modul::Pendaftaran, Modul::Antrean, Modul::Display, Modul::Farmasi, Modul::Pemeriksaan, Modul::Lab, Modul::Laporan, Modul::Kasir], true)) {
            Route::view("modul/{$modul->value}", 'belum-tersedia', ['modul' => $modul])
                ->middleware("modul:{$modul->value}")
                ->name("modul.{$modul->value}");
        }
    }
});

// Rute baku data master: daftar, tambah, ubah, arsip, hapus.
$master = function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('ekspor', 'ekspor')->name('ekspor');
    Route::get('templat', 'templat')->name('templat');
    Route::post('impor', 'impor')->name('impor');
    Route::post('hapus', 'hapusBanyak')->name('hapus');
    Route::put('{id}', 'update')->name('update');
    Route::post('{id}/arsip', 'arsip')->name('arsip');
    Route::delete('{id}', 'destroy')->name('destroy');
};

Route::middleware(['auth', 'modul:konfigurasi'])->group(function () use ($master) {
    Route::get('modul/konfigurasi', [PuskesmasController::class, 'edit'])->name('modul.konfigurasi');
    Route::put('konfigurasi/puskesmas', [PuskesmasController::class, 'update'])->name('konfigurasi.puskesmas');
    Route::get('konfigurasi/logo', [PuskesmasController::class, 'logo'])->name('konfigurasi.logo');
    Route::delete('konfigurasi/logo', [PuskesmasController::class, 'hapusLogo']);

    Route::prefix('konfigurasi/dokumen')->name('dokumen.')->controller(DokumenController::class)->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::post('gambar', 'unggah')->middleware('throttle:20,1,gambar-kop')->name('unggah');
    });

    Route::prefix('konfigurasi/{jenis}')->name('integrasi.')->controller(IntegrasiController::class)->whereIn('jenis', ['bpjs', 'satusehat'])->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::post('uji', 'uji')->name('uji');
        Route::post('rahasia/{nama}', 'tampilkan')->name('rahasia');
    });

    Route::prefix('konfigurasi/bpjs-monitoring')->name('bpjsmon.')->controller(BpjsMonitoringController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('kunjungan/{id}', 'kirimKunjungan')->name('kirim-kunjungan');
    });

    Route::prefix('konfigurasi/satusehat-monitoring')->name('satusehat.')->controller(SatuSehatController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('location', 'sinkronLocation')->name('location');
        Route::post('kirim-ulang', 'kirimUlang')->name('kirim-ulang');
        Route::post('kunjungan/{id}', 'kirimKunjungan')->name('kirim-kunjungan');
    });

    Route::prefix('konfigurasi/bpjs')->name('bpjs.')->controller(BpjsController::class)->group(function () {
        Route::get('referensi/{jenis}', 'referensi')->whereIn('jenis', ['poli', 'nakes', 'tarif', 'obat'])->name('referensi');
        Route::post('referensi/{jenis}', 'terapkan')->whereIn('jenis', ['poli', 'nakes', 'tarif', 'obat'])->name('terapkan');
        Route::get('hfis', 'hfis')->name('hfis');
        Route::post('hfis', 'hfisTerapkan')->name('hfis.terapkan');
    });

    Route::prefix('konfigurasi/pengguna')->name('master.pengguna.')->controller(PenggunaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('{id}', 'update')->name('update');
        Route::delete('{id}', 'destroy')->name('destroy');
        Route::post('hapus', 'hapusBanyak')->name('hapus');
        Route::post('{id}/status', 'status')->name('status');
        Route::post('{id}/password', 'resetPassword')->name('password');
    });

    Route::post('konfigurasi/nakes/satusehat', [NakesController::class, 'sinkronSatuSehat'])->name('master.nakes.satusehat');
    Route::post('konfigurasi/nakes/{id}/sandi', [NakesController::class, 'sandi'])->name('master.nakes.sandi');
    Route::get('konfigurasi/nakes/{id}/jadwal', [JadwalController::class, 'edit'])->name('master.nakes.jadwal');
    Route::put('konfigurasi/nakes/{id}/jadwal', [JadwalController::class, 'update']);

    foreach ([PoliController::class => 'konfigurasi/poli', NakesController::class => 'konfigurasi/nakes', TarifController::class => 'konfigurasi/tarif'] as $controller => $jalur) {
        Route::prefix($jalur)->name('master.'.$controller::SLUG.'.')->controller($controller)->group($master);
    }
});

// Gambar kop dipakai di surat cetak, jadi bisa dibuka semua pengguna puskesmas itu.
Route::get('dokumen/kop/{nama}', [DokumenController::class, 'gambar'])->middleware('auth')->where('nama', '[A-Za-z0-9]+\.(png|jpg|jpeg)')->name('dokumen.gambar');

Route::get('wilayah', [PuskesmasController::class, 'wilayah'])->middleware('auth')->name('wilayah');

Route::middleware(['auth', 'modul:pendaftaran'])->group(function () {
    Route::get('modul/pendaftaran', [KunjunganController::class, 'index'])->name('modul.pendaftaran');
    Route::get('pendaftaran/daftar', [KunjunganController::class, 'create'])->name('kunjungan.daftar');
    Route::get('pendaftaran/tiket/{id}', [KunjunganController::class, 'tiket'])->name('kunjungan.tiket');
    Route::post('pendaftaran/kunjungan/{id}/tahap', [KunjunganController::class, 'tahap'])->name('kunjungan.tahap');
    Route::post('pendaftaran/kunjungan/{id}/panggil', [KunjunganController::class, 'panggil'])->name('kunjungan.panggil');
    Route::put('pendaftaran/kunjungan/{id}', [KunjunganController::class, 'update'])->name('kunjungan.update');
    Route::post('pendaftaran/pasien/{id}/kunjungan', [KunjunganController::class, 'store'])->name('pasien.kunjungan');

    Route::prefix('pendaftaran/pasien')->name('pasien.')->controller(PasienController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('ekspor', [PasienExcelController::class, 'ekspor'])->name('ekspor');
        Route::get('templat', [PasienExcelController::class, 'templat'])->name('templat');
        Route::post('impor', [PasienExcelController::class, 'impor'])->name('impor');
        Route::get('baru', 'create')->name('create');
        Route::get('cek/bpjs', [PasienCekController::class, 'bpjs'])->name('cek.bpjs');
        Route::get('cek/satusehat', [PasienCekController::class, 'satusehat'])->name('cek.satusehat');
        Route::post('/', 'store')->name('store');
        Route::get('{id}', 'show')->name('show');
        Route::get('{id}/ubah', 'edit')->name('edit');
        Route::put('{id}', 'update')->name('update');
        Route::post('{id}/arsip', 'arsip')->name('arsip');
        Route::put('{id}/alergi', 'alergi')->name('alergi');
    });
});

Route::middleware(['auth', 'modul:farmasi'])->group(function () use ($master) {
    foreach ([ObatController::class => 'farmasi/data-obat', GudangController::class => 'farmasi/master-gudang'] as $controller => $jalur) {
        Route::prefix($jalur)->name('master.'.$controller::SLUG.'.')->controller($controller)->group($master);
    }

    // Halaman Farmasi dibuat satu per satu; yang belum jadi memakai halaman sementara.
    Route::get('modul/farmasi', [ResepController::class, 'index'])->name('modul.farmasi');
    Route::get('farmasi/resep-masuk', [ResepController::class, 'index'])->name('farmasi.resep');
    Route::post('farmasi/resep-masuk/{id}/serah', [ResepController::class, 'serahkan'])->name('farmasi.resep.serah');
    Route::get('farmasi/data-obat/{id}/stok', StokObatController::class)->name('farmasi.stok');
    Route::prefix('farmasi/penerimaan-barang')->name('farmasi.penerimaan')->controller(PenerimaanController::class)->group(function () {
        Route::get('/', 'index')->name('');
        Route::get('baru', 'create')->name('.create');
        Route::post('/', 'store')->name('.store');
        Route::get('{id}', 'show')->name('.show');
    });
    foreach (['mutasi' => ['farmasi/mutasi-barang', MutasiController::class], 'opname' => ['farmasi/stock-opname', OpnameController::class]] as $nama => [$jalur, $kelas]) {
        Route::prefix($jalur)->name("farmasi.{$nama}")->controller($kelas)->group(function () {
            Route::get('/', 'index')->name('');
            Route::get('baru', 'create')->name('.create');
            Route::post('/', 'store')->name('.store');
            Route::get('{id}', 'show')->name('.show');
        });
    }
    Route::view('farmasi/distribusi-barang', 'farmasi.belum', ['halaman' => 'Distribusi Barang'])->name('farmasi.distribusi');
});

// Farmasi dan kasir ikut melihat papan antrean; perubahan antrean dan asesmen tetap khusus modul antrean.
Route::get('modul/antrean', [KunjunganController::class, 'index'])->middleware(['auth', 'modul:antrean,farmasi,kasir'])->name('modul.antrean');
Route::post('antrean/{id}/panggil', [KunjunganController::class, 'panggil'])->middleware(['auth', 'modul:antrean,farmasi,kasir'])->name('antrean.panggil');

Route::middleware(['auth', 'modul:antrean'])->group(function () {
    Route::post('antrean/{id}/tahap', [KunjunganController::class, 'tahap'])->name('antrean.tahap');
    Route::put('antrean/{id}', [KunjunganController::class, 'update'])->name('antrean.update');
    Route::get('antrean/{id}/asesmen', [AsesmenController::class, 'edit'])->name('asesmen.edit');
    Route::put('antrean/{id}/asesmen', [AsesmenController::class, 'update'])->name('asesmen.update');
});

Route::middleware(['auth', 'modul:pemeriksaan'])->group(function () {
    Route::get('modul/pemeriksaan', [PemeriksaanController::class, 'index'])->name('modul.pemeriksaan');
    Route::get('pemeriksaan/icd', [PemeriksaanController::class, 'icd'])->name('pemeriksaan.icd');
    Route::prefix('pemeriksaan/{id}/surat')->name('pemeriksaan.surat.')->controller(SuratController::class)->whereUuid('surat')->group(function () {
        Route::post('/', 'simpan')->name('simpan');
        Route::put('{surat}', 'ubah')->name('ubah');
        Route::delete('{surat}', 'hapus')->name('hapus');
        Route::get('{surat}/cetak', 'cetak')->name('cetak');
    });
    Route::prefix('pemeriksaan/rujukan')->name('rujukan.')->controller(RujukanPcareController::class)->group(function () {
        Route::get('spesialis', 'spesialis')->name('spesialis');
        Route::get('spesialis/sarana', 'sarana')->name('sarana');
        Route::get('spesialis/{kode}/subspesialis', 'subspesialis')->name('subspesialis');
        Route::get('faskes', 'faskes')->middleware('throttle:60,1')->name('faskes');
    });
    Route::get('pemeriksaan/{id}', [PemeriksaanController::class, 'edit'])->name('pemeriksaan.edit');
    Route::get('pemeriksaan/{id}/surat-rujukan', [RujukanPcareController::class, 'surat'])->name('pemeriksaan.surat-rujukan');
    Route::get('pemeriksaan/{id}/icare', IcareController::class)->middleware('throttle:30,1,icare')->name('pemeriksaan.icare');
    Route::put('pemeriksaan/{id}', [PemeriksaanController::class, 'update'])->name('pemeriksaan.update');
    Route::put('pemeriksaan/{id}/daftar', [PemeriksaanController::class, 'daftar'])->name('pemeriksaan.daftar');
    Route::post('pemeriksaan/{id}/rujuk-internal', [PemeriksaanController::class, 'rujukInternal'])->name('pemeriksaan.rujuk');
});

Route::middleware(['auth', 'modul:kasir'])->group(function () {
    Route::get('modul/kasir', [PembayaranController::class, 'antrean'])->name('modul.kasir');
    Route::get('kasir/antrean', [PembayaranController::class, 'antrean'])->name('kasir.antrean');
    Route::get('kasir/riwayat', [PembayaranController::class, 'riwayat'])->name('kasir.riwayat');
    Route::post('kasir/pembayaran/{id}/batal', [PembayaranController::class, 'batal'])->name('kasir.batal');
    Route::get('kasir/tutup', [TutupKasirController::class, 'index'])->name('kasir.tutup');
    Route::post('kasir/tutup', [TutupKasirController::class, 'store'])->name('kasir.tutup.simpan');
    Route::post('kasir/bayar/{id}', [PembayaranController::class, 'bayar'])->name('kasir.bayar');
    Route::get('kasir/kwitansi/{id}', [PembayaranController::class, 'kwitansi'])->name('kasir.kwitansi');
});

Route::middleware(['auth', 'modul:laporan'])->group(function () {
    Route::get('modul/laporan', [LaporanController::class, 'dasar'])->name('modul.laporan');
    Route::get('laporan/data-dasar', [LaporanController::class, 'dasar'])->name('laporan.dasar');
    Route::get('laporan/data-dasar/cetak', [LaporanController::class, 'dasarCetak'])->name('laporan.dasar.cetak');
    Route::put('laporan/data-dasar', [LaporanController::class, 'simpanDasar'])->name('laporan.dasar.simpan');
    Route::get('laporan/bulanan', [LaporanController::class, 'bulanan'])->name('laporan.bulanan');
    Route::get('laporan/program/{kunci}', [LaporanController::class, 'program'])->whereNumber('kunci')->name('laporan.program');
    Route::get('laporan/program/{kunci}/cetak', [LaporanController::class, 'programCetak'])->whereNumber('kunci')->name('laporan.program.cetak');
    Route::get('laporan/formulir/{kunci}', [LaporanController::class, 'manual'])->whereNumber('kunci')->name('laporan.manual');
    Route::get('laporan/formulir/{kunci}/cetak', [LaporanController::class, 'manualCetak'])->whereNumber('kunci')->name('laporan.manual.cetak');
    Route::put('laporan/formulir/{kunci}', [LaporanController::class, 'simpanManual'])->whereNumber('kunci')->name('laporan.manual.simpan');
    Route::get('laporan/mingguan', [LaporanController::class, 'mingguan'])->name('laporan.mingguan');
    Route::get('laporan/mingguan/cetak', [LaporanController::class, 'mingguanCetak'])->name('laporan.mingguan.cetak');
    Route::get('laporan/bulanan/cetak', [LaporanController::class, 'bulananCetak'])->name('laporan.bulanan.cetak');
});

Route::middleware(['auth', 'modul:lab'])->group(function () {
    Route::get('modul/lab', [LabPermintaanController::class, 'index'])->name('modul.lab');
    Route::get('lab/permintaan/{id}', [LabPermintaanController::class, 'edit'])->name('lab.hasil');
    Route::get('lab/permintaan/{id}/cetak', [LabPermintaanController::class, 'cetak'])->name('lab.cetak');
    Route::put('lab/permintaan/{id}', [LabPermintaanController::class, 'update'])->name('lab.hasil.simpan');
    Route::get('lab/master', [LabTindakanController::class, 'index'])->name('lab.master');
    Route::prefix('lab/tindakan')->name('lab.')->controller(LabTindakanController::class)->group(function () {
        Route::post('/', 'store')->name('store');
        Route::post('gunakan', 'gunakan')->name('gunakan');
        Route::put('{id}', 'update')->name('update');
        Route::post('{id}/arsip', 'arsip')->name('arsip');
    });
});

Route::middleware(['auth', 'modul:display'])->group(function () {
    Route::get('modul/display', [LayarController::class, 'pengaturan'])->name('modul.display');
    Route::post('modul/display', [LayarController::class, 'ganti'])->name('layar.ganti');
    Route::put('modul/display/suara', [LayarController::class, 'suara'])->name('layar.suara');
    Route::post('modul/display/anjungan', [LayarController::class, 'gantiAnjungan'])->name('anjungan.ganti');
});

// Layar ruang tunggu: tanpa login, diamankan token acak per puskesmas.
// Hitungan batas diberi awalan sendiri agar tidak menghabiskan jatah login dari IP yang sama.
Route::middleware('throttle:120,1,layar')->group(function () {
    Route::get('layar/{token}', [LayarController::class, 'tampil'])->name('layar');
    Route::get('layar/{token}/data', [LayarController::class, 'data'])->name('layar.data');
});

// Anjungan mandiri: tanpa login, diamankan token acak per puskesmas.
Route::prefix('anjungan/{token}')->middleware(['throttle:120,1,anjungan', TautanAnjungan::class])->controller(AnjunganController::class)->group(function () {
    Route::get('/', 'awal')->name('anjungan');
    // Dibatasi lebih ketat: mencegah orang menebak-nebak NIK.
    Route::post('/', 'cek')->middleware('throttle:15,1,anjungan-cek')->name('anjungan.cek');
    Route::get('pilih', 'pilih')->name('anjungan.pilih');
    Route::post('ambil', 'ambil')->name('anjungan.ambil');
    Route::post('checkin', 'checkin')->name('anjungan.checkin');
    Route::post('cetak-ulang', 'cetakUlang')->name('anjungan.cetak-ulang');
    Route::get('tiket', 'tiket')->name('anjungan.tiket');
});
