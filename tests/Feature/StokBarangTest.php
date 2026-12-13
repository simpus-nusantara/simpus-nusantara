<?php

use App\Enums\Peran;
use App\Models\Gudang;
use App\Models\GudangBatch;
use App\Models\GudangItem;
use App\Models\Obat;
use App\Models\Opname;
use App\Models\Penerimaan;
use App\Models\User;
use App\Support\StokGudang;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Context;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

beforeEach(function () {
    $this->withoutVite();
    $this->apotek = User::factory()->create(['peran' => Peran::Apotek]);
    $this->actingAs($this->apotek)->withSession(['masuk_pada' => now()->timestamp]);
    Context::add('puskesmas_id', $this->apotek->puskesmas_id);

    $this->g1 = Gudang::create(['kode' => 'G1', 'nama' => 'Gudang Utama']);
    $this->g2 = Gudang::create(['kode' => 'G2', 'nama' => 'Kamar Obat']);
    $this->obat = Obat::create(['kode' => 'OBT1', 'nama' => 'Paracetamol', 'sediaan' => 'Tablet', 'tipe' => 'Obat', 'satuan_besar' => 'Box', 'isi' => 100, 'satuan_kecil' => 'Tablet', 'stok_minimum' => 0]);
    $this->bhp = Obat::create(['kode' => 'BHP1', 'nama' => 'Kasa', 'sediaan' => 'BHP', 'tipe' => 'BHP', 'satuan_besar' => 'Roll', 'isi' => 10, 'satuan_kecil' => 'Pcs', 'stok_minimum' => 0]);
    $this->stok = fn ($g, $o) => (int) GudangItem::where('gudang_id', $g->id)->where('obat_id', $o->id)->value('stok');
    $this->terima = fn (array $item, array $lain = []) => $this->post('/farmasi/penerimaan-barang', [
        'tanggal' => today()->toDateString(), 'jenis' => 'pembelian', 'gudang_id' => $this->g1->id, 'item' => $item, ...$lain,
    ]);
});

test('penerimaan obat mencatat batch dan menambah stok; satuan besar dikonversi', function () {
    ($this->terima)([['obat_id' => $this->obat->id, 'jumlah' => 2, 'satuan' => 'besar', 'batch' => 'B-001', 'kadaluarsa' => now()->addYear()->toDateString()]])->assertRedirect();

    expect(($this->stok)($this->g1, $this->obat))->toBe(200)
        ->and(GudangBatch::where('batch', 'B-001')->value('stok'))->toBe(200)
        ->and(Penerimaan::first()->nomor)->toStartWith('PB-'.now()->format('Y'));

    $this->get('/farmasi/penerimaan-barang')->assertOk()->assertSee('PB-');
});

test('obat wajib batch dan kedaluwarsa, BHP tidak; barang kedaluwarsa ditolak', function () {
    ($this->terima)([['obat_id' => $this->obat->id, 'jumlah' => 5, 'satuan' => 'kecil']])->assertSessionHasErrors(['item.0.batch', 'item.0.kadaluarsa']);
    ($this->terima)([['obat_id' => $this->obat->id, 'jumlah' => 5, 'satuan' => 'kecil', 'batch' => 'X', 'kadaluarsa' => today()->subDay()->toDateString()]])->assertSessionHasErrors('item.0.kadaluarsa');
    ($this->terima)([['obat_id' => $this->bhp->id, 'jumlah' => 5, 'satuan' => 'kecil']])->assertSessionHasNoErrors()->assertRedirect();
    expect(($this->stok)($this->g1, $this->bhp))->toBe(5);
});

test('penerimaan menolak jenis dan gudang tidak sah', function () {
    ($this->terima)([['obat_id' => $this->bhp->id, 'jumlah' => 1, 'satuan' => 'kecil']], ['jenis' => 'curian'])->assertSessionHasErrors('jenis');
    $lain = User::factory()->create(['peran' => Peran::Apotek]);
    Context::add('puskesmas_id', $lain->puskesmas_id);
    $asing = Gudang::create(['kode' => 'GX', 'nama' => 'Asing']);
    Context::add('puskesmas_id', $this->apotek->puskesmas_id);
    ($this->terima)([['obat_id' => $this->bhp->id, 'jumlah' => 1, 'satuan' => 'kecil']], ['gudang_id' => $asing->id])->assertSessionHasErrors('gudang_id');
});

test('peran tanpa modul farmasi tidak bisa menerima barang', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Kasir]))->withSession(['masuk_pada' => now()->timestamp])
        ->get('/farmasi/penerimaan-barang')->assertForbidden();
});

test('mutasi memindahkan stok per batch dan membawa kedaluwarsa', function () {
    $ed = now()->addYear()->toDateString();
    ($this->terima)([['obat_id' => $this->obat->id, 'jumlah' => 100, 'satuan' => 'kecil', 'batch' => 'B-1', 'kadaluarsa' => $ed], ['obat_id' => $this->obat->id, 'jumlah' => 50, 'satuan' => 'kecil', 'batch' => 'B-2', 'kadaluarsa' => now()->addYears(2)->toDateString()]]);

    $this->post('/farmasi/mutasi-barang', [
        'tanggal' => today()->toDateString(), 'gudang_asal_id' => $this->g1->id, 'gudang_tujuan_id' => $this->g2->id,
        'item' => [['obat_id' => $this->obat->id, 'batch' => 'B-1', 'jumlah' => 30, 'satuan' => 'kecil']],
    ])->assertRedirect();

    expect(($this->stok)($this->g1, $this->obat))->toBe(120)->and(($this->stok)($this->g2, $this->obat))->toBe(30)
        ->and(GudangBatch::where('gudang_id', $this->g1->id)->where('batch', 'B-1')->value('stok'))->toBe(70)
        ->and(GudangBatch::where('gudang_id', $this->g2->id)->where('batch', 'B-1')->first()->kadaluarsa->toDateString())->toBe($ed);
});

test('mutasi ditolak bila stok batch kurang, gudang sama, atau batch tidak ada; tidak ada yang berubah', function () {
    ($this->terima)([['obat_id' => $this->obat->id, 'jumlah' => 10, 'satuan' => 'kecil', 'batch' => 'B-1', 'kadaluarsa' => now()->addYear()->toDateString()]]);
    $kirim = fn (array $item, ?string $tujuan = null) => $this->post('/farmasi/mutasi-barang', ['tanggal' => today()->toDateString(), 'gudang_asal_id' => $this->g1->id, 'gudang_tujuan_id' => $tujuan ?? $this->g2->id, 'item' => $item]);

    $kirim([['obat_id' => $this->obat->id, 'batch' => 'B-1', 'jumlah' => 11, 'satuan' => 'kecil']])->assertSessionHasErrors('item.0.jumlah');
    $kirim([['obat_id' => $this->obat->id, 'batch' => 'B-9', 'jumlah' => 1, 'satuan' => 'kecil']])->assertSessionHasErrors('item.0.jumlah');
    $kirim([['obat_id' => $this->obat->id, 'batch' => 'B-1', 'jumlah' => 1, 'satuan' => 'kecil']], $this->g1->id)->assertSessionHasErrors('gudang_tujuan_id');
    // Baris pertama sah, kedua gagal: seluruh transaksi dibatalkan.
    $kirim([['obat_id' => $this->obat->id, 'batch' => 'B-1', 'jumlah' => 5, 'satuan' => 'kecil'], ['obat_id' => $this->obat->id, 'batch' => 'B-1', 'jumlah' => 6, 'satuan' => 'kecil']])->assertSessionHasErrors();

    expect(($this->stok)($this->g1, $this->obat))->toBe(10)->and(($this->stok)($this->g2, $this->obat))->toBe(0);
});

test('stock opname menyesuaikan stok sistem ke stok fisik dan mencatat selisih', function () {
    ($this->terima)([['obat_id' => $this->obat->id, 'jumlah' => 100, 'satuan' => 'kecil', 'batch' => 'B-1', 'kadaluarsa' => now()->addYear()->toDateString()], ['obat_id' => $this->bhp->id, 'jumlah' => 20, 'satuan' => 'kecil']]);

    $this->post('/farmasi/stock-opname', [
        'tanggal' => today()->toDateString(), 'gudang_id' => $this->g1->id,
        'item' => [
            ['obat_id' => $this->obat->id, 'batch' => 'B-1', 'fisik' => 92, 'keterangan' => 'rusak'],
            ['obat_id' => $this->bhp->id, 'batch' => '', 'fisik' => 25],
            ['obat_id' => $this->obat->id, 'batch' => 'B-NEW', 'kadaluarsa' => now()->addYear()->toDateString(), 'fisik' => 10],
        ],
    ])->assertRedirect();

    $o = Opname::with('item')->first();
    expect(($this->stok)($this->g1, $this->obat))->toBe(102)->and(($this->stok)($this->g1, $this->bhp))->toBe(25)
        ->and($o->item->firstWhere('batch', 'B-1')->selisih)->toBe(-8)->and($o->item->firstWhere('batch', 'B-1')->stok_sistem)->toBe(100)
        ->and($o->item->firstWhere('batch', 'B-NEW')->stok_sistem)->toBe(0)
        ->and(GudangBatch::where('batch', 'B-NEW')->value('stok'))->toBe(10);
    $this->get('/farmasi/stock-opname/'.$o->id)->assertOk()->assertSee('rusak');
});

test('opname menolak stok negatif dan baris ganda', function () {
    $item = ['obat_id' => $this->obat->id, 'batch' => 'B-1', 'fisik' => -1];
    $this->post('/farmasi/stock-opname', ['tanggal' => today()->toDateString(), 'gudang_id' => $this->g1->id, 'item' => [$item]])->assertSessionHasErrors('item.0.fisik');
    $this->post('/farmasi/stock-opname', ['tanggal' => today()->toDateString(), 'gudang_id' => $this->g1->id, 'item' => [[...$item, 'fisik' => 1], [...$item, 'fisik' => 2]]])->assertSessionHas('galat');
});

test('penyerahan resep memotong batch yang paling cepat kedaluwarsa', function () {
    DB::transaction(function () {
        StokGudang::masuk($this->g1->id, $this->obat->id, 10, 'LAMBAT', now()->addYears(2)->toDateString());
        StokGudang::masuk($this->g1->id, $this->obat->id, 10, 'CEPAT', now()->addMonths(3)->toDateString());
        $kurang = StokGudang::keluarOtomatis($this->g1->id, $this->obat->id, 14);
        expect($kurang)->toBeFalse();
    });

    expect(GudangBatch::where('batch', 'CEPAT')->value('stok'))->toBe(0)->and(GudangBatch::where('batch', 'LAMBAT')->value('stok'))->toBe(6)
        ->and(($this->stok)($this->g1, $this->obat))->toBe(6);
});

test('semua halaman penerimaan, mutasi, dan opname tampil', function () {
    ($this->terima)([['obat_id' => $this->bhp->id, 'jumlah' => 5, 'satuan' => 'kecil']]);
    foreach (['/farmasi/penerimaan-barang', '/farmasi/penerimaan-barang/baru', '/farmasi/mutasi-barang', '/farmasi/mutasi-barang/baru', '/farmasi/stock-opname', '/farmasi/stock-opname/baru'] as $url) {
        $this->get($url)->assertOk();
    }
    $this->get('/farmasi/penerimaan-barang/'.Penerimaan::value('id'))->assertOk()->assertSee('Kasa');
});

test('daftar penerimaan bisa difilter menurut rentang tanggal', function () {
    foreach (['2026-01-10', '2026-02-15'] as $tgl) {
        ($this->terima)([['obat_id' => $this->bhp->id, 'jumlah' => 1, 'satuan' => 'kecil']], ['tanggal' => $tgl]);
    }

    $this->get('/farmasi/penerimaan-barang?dari=2026-02-01&sampai=2026-02-28')->assertOk()->assertSee('15-02-2026')->assertDontSee('10-01-2026');
    $this->get('/farmasi/penerimaan-barang?dari=bukan-tanggal')->assertOk()->assertSee('10-01-2026');
});

test('halaman stok obat menampilkan stok per gudang dan batch', function () {
    ($this->terima)([['obat_id' => $this->obat->id, 'jumlah' => 2, 'satuan' => 'besar', 'batch' => 'B-STOK', 'kadaluarsa' => now()->addMonth()->toDateString()]]);

    $this->get('/farmasi/data-obat')->assertOk()->assertSee('Stok');
    $this->get('/farmasi/data-obat/'.$this->obat->id.'/stok')->assertOk()
        ->assertSee('Gudang Utama')->assertSee('Kamar Obat')->assertSee('B-STOK')->assertSee('200')->assertSee('2 Box');
});

test('stok obat: cari batch, filter segera kedaluwarsa, dan paging', function () {
    $kirim = fn ($batch, $ed) => ($this->terima)([['obat_id' => $this->obat->id, 'jumlah' => 5, 'satuan' => 'kecil', 'batch' => $batch, 'kadaluarsa' => $ed]]);
    $kirim('DEKAT-1', now()->addMonth()->toDateString());
    $kirim('JAUH-1', now()->addYear()->toDateString());
    foreach (range(1, 12) as $i) {
        $kirim("BANYAK-$i", now()->addYears(2)->toDateString());
    }
    $url = '/farmasi/data-obat/'.$this->obat->id.'/stok';

    $this->get($url.'?q=jauh')->assertOk()->assertSee('JAUH-1')->assertDontSee('DEKAT-1');
    $this->get($url.'?ed=segera')->assertOk()->assertSee('DEKAT-1')->assertDontSee('JAUH-1');
    $this->get($url.'?ed=lewat')->assertOk()->assertDontSee('DEKAT-1')->assertSee('Tidak ada batch yang cocok');
    $this->get($url.'?ukuran=5')->assertOk()->assertSee('Menampilkan 1–5 dari 14 data');
    $this->get($url.'?ukuran=5&page=3')->assertOk()->assertSee('Menampilkan 11–14 dari 14 data');
    $this->get($url.'?gudang='.$this->g2->id)->assertOk()->assertSee('Tidak ada batch yang cocok');
});

test('data obat: kolom stok, ekspor, templat, dan impor Excel', function () {
    ($this->terima)([['obat_id' => $this->obat->id, 'jumlah' => 2, 'satuan' => 'besar', 'batch' => 'B-1', 'kadaluarsa' => now()->addYear()->toDateString()]]);
    $this->get('/farmasi/data-obat')->assertOk()->assertSee('Stok')->assertSee('200')->assertSee('Import Excel')->assertSee('Export Excel');
    $this->get('/farmasi/data-obat/ekspor')->assertOk();
    $this->get('/farmasi/data-obat/templat')->assertOk();

    $berkas = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
    $w = new Writer;
    $w->openToFile($berkas);
    $w->addRow(Row::fromValues(['Kode Barang', 'Kode KFA Kemenkes', 'Nama Obat / BHP', 'Bentuk Sediaan', 'Tipe', 'Satuan Terbesar', 'Isi (satuan terkecil per satuan terbesar)', 'Satuan Terkecil', 'Stok Minimum (dalam satuan terkecil)']));
    $w->addRow(Row::fromValues(['IMP1', '', '=HYPERLINK("http://x")', 'tablet', 'obat', 'Box', 100, 'Tablet', 50]));
    $w->addRow(Row::fromValues(['OBT1', '', 'Duplikat kode', 'Tablet', 'Obat', 'Box', 10, 'Tablet', 0]));
    $w->addRow(Row::fromValues(['IMP2', '', 'Salah satuan', 'Tablet', 'Obat', 'Box', 'abc', 'Tablet', 0]));
    $w->close();

    $r = $this->post('/farmasi/data-obat/impor', ['berkas' => new UploadedFile($berkas, 'obat.xlsx', null, null, true)]);
    $r->assertRedirect()->assertSessionHas('status', '1 data diimpor, 2 baris dilewati.');
    expect(session('galat_impor'))->toHaveCount(2);
    $o = Obat::where('kode', 'IMP1')->first();
    expect($o->sediaan)->toBe('Tablet')->and($o->tipe)->toBe('Obat')->and((int) $o->isi)->toBe(100)->and($o->nama)->toBe('=HYPERLINK("http://x")');

    $salah = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
    $w = new Writer;
    $w->openToFile($salah);
    $w->addRow(Row::fromValues(['Foo', 'Bar']));
    $w->close();
    $this->post('/farmasi/data-obat/impor', ['berkas' => new UploadedFile($salah, 'x.xlsx', null, null, true)])->assertSessionHas('galat');
});
