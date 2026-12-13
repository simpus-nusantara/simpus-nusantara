<?php

namespace App\Http\Controllers\Master;

use App\Models\Gudang;
use App\Models\Kunjungan;
use App\Models\Nakes;
use App\Models\NakesJadwal;
use App\Models\Poli;
use Illuminate\Database\Eloquent\Model;

class PoliController extends MasterController
{
    public const SLUG = 'poli';

    public const JUDUL = 'Poli / Unit';

    protected const HALAMAN = 'Poli & Unit';

    protected const KELAS = Poli::class;

    protected const REFERENSI = 'Poli';

    protected const UNIK = ['bpjs'];

    protected const GRID = 'grid-cols-[44px_minmax(0,1.5fr)_130px_135px_120px_120px_minmax(0,1.1fr)_110px_220px]';

    protected const CATATAN = 'Poli yang sudah dipakai (nakes, jadwal, atau kunjungan) tidak bisa dihapus, hanya diarsipkan.';

    public function kolom(): array
    {
        return [
            'nama' => ['label' => 'Nama Poli / Unit', 'full' => true, 'ph' => 'mis. Poli Gigi & Mulut', 'rules' => ['required', 'string', 'max:120']],
            'awalan' => ['label' => 'Awalan Nomor Antrean', 'ph' => 'satu huruf', 'rules' => ['required', 'string', 'size:1']],
            'bpjs' => ['label' => 'Kode Poli BPJS', 'ph' => 'mis. 001 (kosongkan untuk unit penunjang)', 'rules' => ['nullable', 'string', 'max:20']],
            'location_id' => ['label' => 'ID Location SatuSehat', 'ph' => 'otomatis saat sinkronisasi SatuSehat', 'rules' => ['nullable', 'string', 'max:64']],
            'jenis' => ['full' => false] + $this->pilihan('Jenis Unit', ['Pelayanan', 'Penunjang']),
            'jenis_poli' => ['full' => false] + $this->pilihan('Jenis Poli', ['Poli Sakit', 'Poli Sehat'], false),
            'gudang_id' => $this->relasi('Gudang', Gudang::class, 'gudang_id'),
        ];
    }

    protected function tabel(): array
    {
        return [
            'nama' => ['label' => 'Nama Poli / Unit', 'urut' => 'nama'],
            'awalan' => ['label' => 'Awalan Antrean', 'urut' => 'awalan'],
            'bpjs' => ['label' => 'Kode Poli BPJS', 'urut' => 'bpjs'],
            'jenis' => ['label' => 'Jenis Unit', 'urut' => 'jenis'],
            'jenis_poli' => ['label' => 'Jenis Poli', 'urut' => 'jenis_poli', 'badge' => fn (string $t) => match ($t) {
                'Poli Sakit' => 'b-g', 'Poli Sehat' => 'b-b', default => null
            }],
            'gudang_id' => ['label' => 'Gudang', 'urut' => 'gudang_id'],
            '_status' => $this->statusKolom(),
        ];
    }

    protected function dipakai(Model $baris): bool
    {
        return Kunjungan::where('poli_id', $baris->getKey())->exists()
            || Nakes::where('poli_id', $baris->getKey())->exists()
            || NakesJadwal::where('poli_id', $baris->getKey())->exists();
    }
}
