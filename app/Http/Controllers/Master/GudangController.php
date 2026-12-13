<?php

namespace App\Http\Controllers\Master;

use App\Models\Gudang;
use App\Models\Poli;
use Illuminate\Database\Eloquent\Model;

class GudangController extends MasterController
{
    public const SLUG = 'gudang';

    public const JUDUL = 'Gudang';

    protected const HALAMAN = 'Gudang';

    protected const KELAS = Gudang::class;

    protected const UNIK = ['kode', 'nama'];

    protected const GRID = 'grid-cols-[44px_160px_minmax(0,1fr)_110px_220px]';

    protected const CATATAN = 'Gudang yang sudah dipakai poli/unit tidak bisa dihapus, hanya diarsipkan.';

    public function kolom(): array
    {
        return [
            'kode' => ['label' => 'ID Gudang', 'ph' => 'mis. GDG-01', 'rules' => ['required', 'string', 'max:20']],
            'nama' => ['label' => 'Nama Gudang', 'ph' => 'mis. Gudang Farmasi', 'rules' => ['required', 'string', 'max:120']],
            'location_id' => ['label' => 'ID Location SatuSehat', 'ph' => 'otomatis saat sinkronisasi SatuSehat', 'rules' => ['nullable', 'string', 'max:64']],
        ];
    }

    protected function tabel(): array
    {
        return [
            'kode' => ['label' => 'ID Gudang', 'urut' => 'kode'],
            'nama' => ['label' => 'Nama Gudang', 'urut' => 'nama'],
            '_status' => $this->statusKolom(),
        ];
    }

    protected function dipakai(Model $baris): bool
    {
        return Poli::where('gudang_id', $baris->getKey())->exists();
    }
}
