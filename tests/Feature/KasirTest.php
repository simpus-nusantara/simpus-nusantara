<?php

use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Models\Kunjungan;
use App\Models\LabTindakan;
use App\Models\Pasien;
use App\Models\Pembayaran;
use App\Models\Pemeriksaan;
use App\Models\Poli;
use App\Models\Registrasi;
use App\Models\User;
use App\Support\Terbilang;
use Illuminate\Support\Facades\Context;

beforeEach(function () {
    $this->withoutVite();
    $this->kasir = User::factory()->create(['peran' => Peran::Kasir]);
    $this->actingAs($this->kasir)->withSession(['masuk_pada' => now()->timestamp]);
    Context::add('puskesmas_id', $this->kasir->puskesmas_id);

    $poli = Poli::create(['nama' => 'Poli Umum', 'awalan' => 'A', 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sakit']);
    $pasien = Pasien::create(['no_rm' => 'RM-0001', 'nama' => 'Budi Santoso', 'jk' => 'L', 'tgl_lahir' => '1990-05-10', 'jaminan' => 'Umum']);
    $reg = Registrasi::create(['pasien_id' => $pasien->id, 'tanggal' => today(), 'no_registrasi' => 'REG-1', 'jaminan' => 'Umum', 'pj_nama' => 'Budi', 'pj_hubungan' => 'Pasien Sendiri']);
    $this->kunjungan = Kunjungan::create([
        'registrasi_id' => $reg->id, 'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'tanggal' => today(), 'no_antrean' => 'A-001',
        'jaminan' => 'Umum', 'keluhan' => 'demam', 'tahap' => TahapKunjungan::Kasir, 'pj_nama' => 'Budi', 'pj_hubungan' => 'Pasien Sendiri',
    ]);
    LabTindakan::create(['kode' => 'GDS', 'nama' => 'Gula Darah Sewaktu', 'kelompok' => 'Kimia Klinik', 'tarif' => 20000]);
    $this->p = Pemeriksaan::create([
        'kunjungan_id' => $this->kunjungan->id, 'pasien_id' => $pasien->id, 'keluhan_utama' => 'demam', 'diagnosa' => [], 'resep' => [],
        'tindakan' => [['kode' => 'T1', 'nama' => 'Pemeriksaan Umum', 'tarif' => 15000, 'qty' => 2]],
        'lab_order' => [['kode' => 'GDS', 'nama' => 'Gula Darah Sewaktu', 'hasil' => '', 'satuan' => '', 'permintaan' => 1]],
    ]);
});

test('rincian tagihan memuat tindakan dan lab; terbilang rupiah', function () {
    expect($this->p->rincianTagihan())->toHaveCount(2)->and($this->p->tagihan())->toBe(50000)
        ->and(Terbilang::rupiah(50000))->toBe('lima puluh ribu rupiah')->and(Terbilang::rupiah(1_250_000))->toBe('satu juta dua ratus lima puluh ribu rupiah')
        ->and(Terbilang::rupiah(111))->toBe('seratus sebelas rupiah')->and(Terbilang::rupiah(2015))->toBe('dua ribu lima belas rupiah');
});

test('daftar kunjungan menampilkan tombol pembayaran dengan rincian tagihan', function () {
    // Resep ada, tetapi di tahap kasir tombol Lihat Resep tidak ditampilkan.
    $this->p->update(['resep' => [['obat_id' => 'x', 'nama' => 'Parasetamol', 'kode' => 'PCT', 'qty' => 10, 'aturan' => '3x1']]]);
    $admin = User::factory()->create(['peran' => Peran::Admin, 'puskesmas_id' => $this->kasir->puskesmas_id]);
    $this->actingAs($admin)->get('/modul/pendaftaran?tab=5')->assertOk()->assertSee('Pembayaran')->assertSee('Pemeriksaan Umum')->assertSee('Gula Darah Sewaktu')->assertDontSee('Lihat Resep');
});

test('bayar tunai: kembalian dihitung, kunjungan selesai, kwitansi tercetak', function () {
    $this->post("/kasir/bayar/{$this->kunjungan->id}", ['metode' => 'Tunai', 'dibayar' => 40000])->assertSessionHas('galat');
    $this->post("/kasir/bayar/{$this->kunjungan->id}", ['metode' => 'Cek'])->assertSessionHasErrors('metode');
    expect($this->kunjungan->fresh()->tahap)->toBe(TahapKunjungan::Kasir);

    $r = $this->post("/kasir/bayar/{$this->kunjungan->id}", ['metode' => 'Tunai', 'dibayar' => 100000]);
    $bayar = Pembayaran::firstOrFail();
    $r->assertRedirect("/kasir/kwitansi/{$bayar->id}");
    expect($bayar->total)->toBe(50000)->and($bayar->kembalian)->toBe(50000)->and($bayar->kasir)->toBe($this->kasir->nama)->and($bayar->no_kwitansi)->toStartWith('KW-')
        ->and($this->kunjungan->fresh()->tahap)->toBe(TahapKunjungan::Selesai);

    $this->get("/kasir/kwitansi/{$bayar->id}")->assertOk()->assertSee('KWITANSI')->assertSee($bayar->no_kwitansi)->assertSee('Budi Santoso')->assertSee('Pemeriksaan Umum')
        ->assertSee('Rp 50.000')->assertSee('Lima puluh ribu rupiah')->assertSee('Kembalian')->assertSee($this->kasir->nama);

    // Tidak bisa dibayar dua kali.
    $this->post("/kasir/bayar/{$this->kunjungan->id}", ['metode' => 'Tunai', 'dibayar' => 100000])->assertSessionHas('galat');
    expect(Pembayaran::count())->toBe(1);
});

test('non-tunai dibayar pas dan hanya peran kasir yang boleh', function () {
    $this->post("/kasir/bayar/{$this->kunjungan->id}", ['metode' => 'QRIS'])->assertRedirect();
    expect(Pembayaran::firstOrFail())->metode->toBe('QRIS')->dibayar->toBe(50000)->kembalian->toBe(0);

    $loket = User::factory()->create(['peran' => Peran::Loket, 'puskesmas_id' => $this->kasir->puskesmas_id]);
    $this->actingAs($loket)->post("/kasir/bayar/{$this->kunjungan->id}", ['metode' => 'QRIS'])->assertForbidden();
    $this->get('/kasir/kwitansi/'.Pembayaran::firstOrFail()->id)->assertForbidden();
});
