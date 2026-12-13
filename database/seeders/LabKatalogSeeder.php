<?php

namespace Database\Seeders;

use App\Models\LabKatalog;
use App\Models\LabKatalogParameter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Katalog tindakan lab (lihat data/lab_katalog.json). Aman dijalankan berulang: baris diperbarui
 * berdasarkan kode, dan pilihan puskesmas tidak tersentuh. Dibutuhkan juga di produksi.
 */
class LabKatalogSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode((string) file_get_contents(__DIR__.'/data/lab_katalog.json'), true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($data) {
            foreach ($data['tindakan'] as $t) {
                LabKatalog::updateOrCreate(['kode' => $t['kode']], [
                    'nama' => $t['nama'], 'kelompok' => $t['kelompok'], 'spesimen' => $t['spesimen'] ?? null, 'versi' => $data['versi'],
                ]);

                foreach (array_values($t['parameter']) as $i => $p) {
                    LabKatalogParameter::updateOrCreate(['katalog_kode' => $t['kode'], 'urut' => $i + 1], [
                        'nama' => $p['nama'], 'satuan' => $p['satuan'] ?? null, 'rujukan' => $p['rujukan'] ?? null,
                    ]);
                }

                // Parameter yang dihapus dari katalog ikut dihapus.
                LabKatalogParameter::where('katalog_kode', $t['kode'])->where('urut', '>', count($t['parameter']))->delete();
            }
        });
    }
}
