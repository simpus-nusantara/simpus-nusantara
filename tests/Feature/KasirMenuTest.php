<?php

use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Models\Kunjungan;
use App\Models\Pasien;
use App\Models\Pembayaran;
use App\Models\Pemeriksaan;
use App\Models\Poli;
use App\Models\Registrasi;
use App\Models\TutupKasir;
use App\Models\User;
use Illuminate\Support\Facades\Context;

beforeEach(function () {
    $this->withoutVite();
    $this->kasir = User::factory()->create(['peran' => Peran::Kasir, 'nama' => 'Kasir Satu']);
    $this->admin = User::factory()->create(['peran' => Peran::Admin, 'puskesmas_id' => $this->kasir->puskesmas_id]);
    $this->actingAs($this->kasir)->withSession(['masuk_pada' => now()->timestamp]);
    Context::add('puskesmas_id', $this->kasir->puskesmas_id);
    $this->poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sakit']);

    $this->buat = function (string $nama, int $tarif = 20000): Kunjungan {
        static $n = 0;
        $n++;
        $pasien = Pasien::create(['no_rm' => "RM-{$n}", 'nama' => $nama, 'jk' => 'L', 'tgl_lahir' => '1990-05-10', 'jaminan' => 'Umum']);
        $reg = Registrasi::create(['pasien_id' => $pasien->id, 'tanggal' => today(), 'no_registrasi' => "REG-{$n}", 'jaminan' => 'Umum', 'pj_nama' => 'X', 'pj_hubungan' => 'Pasien Sendiri']);
        $k = Kunjungan::create(['registrasi_id' => $reg->id, 'pasien_id' => $pasien->id, 'poli_id' => $this->poli->id, 'tanggal' => today(), 'no_antrean' => "A-{$n}", 'jaminan' => 'Umum', 'keluhan' => 'x', 'tahap' => TahapKunjungan::Kasir, 'pj_nama' => 'X', 'pj_hubungan' => 'Pasien Sendiri']);
        Pemeriksaan::create(['kunjungan_id' => $k->id, 'pasien_id' => $pasien->id, 'keluhan_utama' => 'x', 'diagnosa' => [], 'resep' => [], 'tindakan' => [['kode' => 'T1', 'nama' => 'Pemeriksaan Umum', 'tarif' => $tarif, 'qty' => 1]], 'lab_order' => []]);

        return $k;
    };
    $this->bayar = fn (Kunjungan $k, string $metode = 'Tunai', ?int $dibayar = null) => $this->post("/kasir/bayar/{$k->id}", ['metode' => $metode, 'dibayar' => $dibayar ?? 50000]);
});

test('antrean pembayaran menampilkan pasien yang menunggu dan total tagihan', function () {
    ($this->buat)('Budi Antre', 35000);
    $this->get('/modul/kasir')->assertOk()->assertSee('Budi Antre')->assertSee('Rp 35.000')->assertSee('Antrean Pembayaran');
});

test('pembayaran mencatat kasir_id dan keluar dari antrean', function () {
    $k = ($this->buat)('Siti Bayar');
    ($this->bayar)($k)->assertRedirect();
    expect(Pembayaran::first()->kasir_id)->toBe($this->kasir->id);
    $this->get('/kasir/antrean')->assertOk()->assertDontSee('Siti Bayar');
    $this->get('/kasir/riwayat')->assertOk()->assertSee('Siti Bayar')->assertSee('KW-')->assertSee('Lunas');
});

test('riwayat bisa difilter menurut cara bayar, tanggal, dan pencarian', function () {
    ($this->bayar)(($this->buat)('Pasien Tunai'));
    ($this->bayar)(($this->buat)('Pasien Qris'), 'QRIS');

    $this->get('/kasir/riwayat?metode=QRIS')->assertSee('Pasien Qris')->assertDontSee('Pasien Tunai');
    $this->get('/kasir/riwayat?q=Tunai')->assertSee('Pasien Tunai')->assertDontSee('Pasien Qris');
    $this->get('/kasir/riwayat?dari=2020-01-01&sampai=2020-01-31')->assertSee('Tidak ada pembayaran');
});

test('hanya Admin yang bisa membatalkan; kunjungan kembali ke antrean dan bisa dibayar ulang', function () {
    $k = ($this->buat)('Pasien Batal');
    ($this->bayar)($k);
    $bayar = Pembayaran::first();

    $this->post("/kasir/pembayaran/{$bayar->id}/batal", ['alasan' => 'salah input'])->assertForbidden();

    $this->actingAs($this->admin)->withSession(['masuk_pada' => now()->timestamp]);
    $this->post("/kasir/pembayaran/{$bayar->id}/batal", ['alasan' => 'x'])->assertSessionHasErrors('alasan');
    $this->post("/kasir/pembayaran/{$bayar->id}/batal", ['alasan' => 'salah input'])->assertSessionHas('status');

    expect($bayar->fresh()->batal_at)->not->toBeNull()->and($bayar->fresh()->batal_oleh)->toBe($this->admin->nama)
        ->and($k->fresh()->tahap)->toBe(TahapKunjungan::Kasir);
    $this->post("/kasir/pembayaran/{$bayar->id}/batal", ['alasan' => 'sekali lagi'])->assertSessionHas('galat');

    // Dibayar ulang: kwitansi lama tetap ada berstatus batal.
    ($this->bayar)($k)->assertRedirect();
    expect(Pembayaran::count())->toBe(2)->and(Pembayaran::aktif()->count())->toBe(1);
    $this->get('/kasir/riwayat')->assertSee('Dibatalkan');
    $this->get('/kasir/kwitansi/'.$bayar->id)->assertOk()->assertSee('DIBATALKAN');
});

test('tutup kasir: rekap per cara bayar mengabaikan yang batal, selisih tunai tercatat, tidak bisa ditutup dua kali', function () {
    ($this->bayar)(($this->buat)('A', 20000));
    ($this->bayar)(($this->buat)('B', 30000), 'QRIS');
    $batal = ($this->buat)('C', 10000);
    ($this->bayar)($batal);
    Pembayaran::where('kunjungan_id', $batal->id)->update(['batal_at' => now()]);

    $this->get('/kasir/tutup')->assertOk()->assertSee('Rp 20.000')->assertSee('Rp 30.000')->assertSee('Rp 50.000')->assertSee('1 pembayaran dibatalkan');

    $this->post('/kasir/tutup', ['tanggal' => today()->toDateString(), 'tunai_fisik' => 19000, 'catatan' => 'uang kembalian'])->assertRedirect();
    $t = TutupKasir::first();
    expect($t->total)->toBe(50000)->and($t->tunai_sistem)->toBe(20000)->and($t->tunai_fisik)->toBe(19000)->and($t->selisih)->toBe(-1000)
        ->and($t->jumlah_transaksi)->toBe(2)->and($t->jumlah_batal)->toBe(1);

    $this->post('/kasir/tutup', ['tanggal' => today()->toDateString(), 'tunai_fisik' => 20000])->assertSessionHas('galat');
    expect(TutupKasir::count())->toBe(1);
    $this->get('/kasir/tutup')->assertOk()->assertSee('Kas sudah ditutup');
});

test('pembayaran tidak bisa dibatalkan setelah kas hari itu ditutup', function () {
    ($this->bayar)(($this->buat)('A', 20000));
    $this->post('/kasir/tutup', ['tanggal' => today()->toDateString(), 'tunai_fisik' => 20000]);

    $this->actingAs($this->admin)->withSession(['masuk_pada' => now()->timestamp]);
    $this->post('/kasir/pembayaran/'.Pembayaran::first()->id.'/batal', ['alasan' => 'salah input'])->assertSessionHas('galat');
    expect(Pembayaran::first()->batal_at)->toBeNull();
});

test('peran lain tidak bisa membuka menu kasir', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Loket]))->withSession(['masuk_pada' => now()->timestamp]);
    foreach (['/modul/kasir', '/kasir/riwayat', '/kasir/tutup'] as $url) {
        $this->get($url)->assertForbidden();
    }
});
