<?php

namespace App\Http\Controllers\Master;

use App\Models\GudangItem;
use App\Models\Obat;
use Illuminate\Database\Eloquent\Model;

class ObatController extends MasterController
{
    public const SLUG = 'obat';

    public const JUDUL = 'Obat / BHP';

    protected const HALAMAN = 'Obat & BHP';

    protected const KELAS = Obat::class;

    protected const REFERENSI = 'Obat';

    public const EKSPOR = true;

    public const IMPOR = true;

    protected const UNIK = ['kode'];

    protected const GRID = 'grid-cols-[44px_130px_minmax(0,1.6fr)_100px_190px_100px_110px_80px_100px_90px_290px]';

    protected const CATATAN = 'Barang yang diarsipkan tidak muncul lagi sebagai pilihan baru.';

    private const SATUAN = [
        'Tablet', 'Kaplet', 'Kapsul', 'Strip', 'Blister', 'Box', 'Dus', 'Botol', 'Tube', 'Vial',
        'Ampul', 'Sachet', 'Pot', 'Kotak', 'Pak', 'Pcs', 'Pasang', 'Lembar', 'Set', 'ml', 'gram',
    ];

    public function kolom(): array
    {
        return [
            'kode' => ['label' => 'Kode Barang', 'ph' => 'mis. OB-000123', 'rules' => ['required', 'string', 'max:20']],
            'kfa' => ['label' => 'Kode KFA Kemenkes', 'ph' => 'opsional', 'rules' => ['nullable', 'string', 'max:40']],
            'nama' => ['label' => 'Nama Obat / BHP', 'full' => true, 'ph' => 'mis. Paracetamol 500 mg', 'rules' => ['required', 'string', 'max:120']],
            'sediaan' => $this->pilihan('Bentuk Sediaan', ['Tablet', 'Kapsul', 'Sirup', 'Salep', 'Injeksi', 'BHP']),
            'tipe' => $this->pilihan('Tipe', ['Obat', 'BHP']),
            'satuan_besar' => ['full' => false] + $this->pilihan('Satuan Terbesar', self::SATUAN, true, 'select'),
            'isi' => ['label' => 'Isi (satuan terkecil per satuan terbesar)', 'type' => 'number', 'ph' => 'mis. 100', 'rules' => ['required', 'integer', 'min:1', 'max:1000000']],
            'satuan_kecil' => $this->pilihan('Satuan Terkecil', self::SATUAN, true, 'select'),
            'stok_minimum' => ['label' => 'Stok Minimum (dalam satuan terkecil)', 'type' => 'number', 'full' => true, 'ph' => '0', 'rules' => ['required', 'integer', 'min:0', 'max:1000000000']],
        ];
    }

    /** Total stok semua gudang per obat (satuan terkecil), dimuat sekali per permintaan. @return array<string, int> */
    private function stok(): array
    {
        return $this->stokCache ??= GudangItem::query()->selectRaw('obat_id, sum(stok) as total')->groupBy('obat_id')->pluck('total', 'obat_id')->map(fn ($n) => (int) $n)->all();
    }

    /** @var array<string, int>|null */
    private ?array $stokCache = null;

    protected function contohImpor(): array
    {
        return ['kode' => 'OB-000123', 'kfa' => '', 'nama' => 'Paracetamol 500 mg', 'sediaan' => 'Tablet', 'tipe' => 'Obat', 'satuan_besar' => 'Box', 'isi' => '100', 'satuan_kecil' => 'Tablet', 'stok_minimum' => '200'];
    }

    protected function tabel(): array
    {
        return [
            'kode' => ['label' => 'Kode', 'urut' => 'kode'],
            'nama' => ['label' => 'Nama Obat / BHP', 'urut' => 'nama'],
            'sediaan' => ['label' => 'Sediaan', 'urut' => 'sediaan'],
            'satuan_besar' => ['label' => 'Konversi Satuan', 'urut' => 'satuan_besar', 'teks' => fn (Model $o) => "1 {$o->getAttribute('satuan_besar')} = {$o->getAttribute('isi')} {$o->getAttribute('satuan_kecil')}"],
            'stok_minimum' => ['label' => 'Stok Min', 'urut' => 'stok_minimum', 'num' => true],
            'kfa' => ['label' => 'Kode KFA', 'urut' => 'kfa'],
            'tipe' => ['label' => 'Tipe', 'urut' => 'tipe'],
            'stok' => ['label' => 'Stok', 'urut' => '(select coalesce(sum(gi.stok), 0) from gudang_item gi where gi.obat_id = obat.id)', 'num' => true, 'teks' => fn (Model $o) => number_format($this->stok()[$o->getKey()] ?? 0, 0, ',', '.')],
            '_status' => $this->statusKolom(),
        ];
    }

    /** @return array{0: string, 1: string, 2: string} */
    protected function tautan(Model $baris): array
    {
        return ['Stok', route('farmasi.stok', $baris->getKey()), 'fa-boxes-stacked'];
    }

    /** @return array{0: string, 1: array<string, string>} */
    protected function tab(): array
    {
        return ['tipe', ['Obat' => 'Obat', 'BHP' => 'BHP']];
    }
}
