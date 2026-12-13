<?php

namespace App\Http\Controllers\Master;

use App\Models\Tarif;
use Illuminate\Database\Eloquent\Model;

class TarifController extends MasterController
{
    public const SLUG = 'tarif';

    public const JUDUL = 'Tindakan';

    protected const HALAMAN = 'Tindakan & Tarif';

    protected const KELAS = Tarif::class;

    public const EKSPOR = true;

    protected const REFERENSI = 'Tindakan';

    protected const UNIK = ['kode'];

    protected const GRID = 'grid-cols-[44px_120px_minmax(0,1.6fr)_150px_120px_140px_110px_220px]';

    protected const CATATAN = 'Tindakan yang diarsipkan tidak muncul lagi sebagai pilihan baru.';

    public function kolom(): array
    {
        return [
            'kode' => ['label' => 'Kode', 'ph' => 'mis. TM-014', 'rules' => ['required', 'string', 'max:20']],
            'icd9' => ['label' => 'Kode ICD-9-CM', 'ph' => 'mis. 86.59', 'rules' => ['nullable', 'string', 'max:8', 'exists:icd9,kode']],
            'nama' => ['label' => 'Nama Tindakan', 'full' => true, 'ph' => 'mis. Hecting luka (ringan)', 'rules' => ['required', 'string', 'max:120']],
            'kategori' => $this->pilihan('Kategori', ['Pendaftaran', 'Pemeriksaan', 'Tindakan', 'Laboratorium']),
            'tarif' => ['label' => 'Tarif (Rp)', 'type' => 'number', 'full' => true, 'ph' => '0', 'rules' => ['required', 'integer', 'min:0', 'max:1000000000']],
        ];
    }

    protected function tabel(): array
    {
        return [
            'kode' => ['label' => 'Kode', 'urut' => 'kode'],
            'nama' => ['label' => 'Nama Tindakan', 'urut' => 'nama'],
            'kategori' => ['label' => 'Kategori', 'urut' => 'kategori'],
            'icd9' => ['label' => 'ICD-9-CM', 'urut' => 'icd9'],
            'tarif' => ['label' => 'Tarif', 'urut' => 'sarana + pelayanan', 'num' => true, 'teks' => fn (Model $t) => 'Rp '.number_format($t->getAttribute('tarif'), 0, ',', '.')],
            '_status' => $this->statusKolom(),
        ];
    }
}
