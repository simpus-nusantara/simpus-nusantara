<?php

namespace Database\Seeders;

use App\Enums\Peran;
use App\Models\Gudang;
use App\Models\Obat;
use App\Models\Poli;
use App\Models\Puskesmas;
use App\Models\Tarif;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Context;

/** Data referensi (semua lingkungan) dan akun demo (hanya komputer developer). */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([ReferensiSeeder::class, LabKatalogSeeder::class]);

        if (! app()->environment('local', 'testing')) {
            $this->command?->warn('Seeder demo dilewati: hanya untuk lingkungan local.');

            return;
        }

        $puskesmas = Puskesmas::firstOrCreate(['nama' => 'Puskesmas Demo']);

        $akun = [
            ['admin', 'Admin Demo', Peran::Admin, 'admin123'],
            ['loket1', 'Petugas Loket', Peran::Loket, 'simpus123'],
            ['sari.b', 'Sari (Perawat)', Peran::Perawat, 'simpus123'],
            ['rina.k', 'dr. Rina', Peran::Dokter, 'simpus123'],
            ['lab1', 'Petugas Lab', Peran::Lab, 'simpus123'],
            ['dian.a', 'Dian (Apoteker)', Peran::Apotek, 'simpus123'],
            ['kasir1', 'Petugas Kasir', Peran::Kasir, 'simpus123'],
            ['kepala1', 'Kepala Puskesmas', Peran::Kepala, 'simpus123'],
        ];

        foreach ($akun as [$username, $nama, $peran, $password]) {
            User::firstOrCreate(
                ['username' => $username],
                ['email' => $username.'@simpus.test', 'puskesmas_id' => $puskesmas->id, 'nama' => $nama, 'peran' => $peran, 'password' => $password],
            );
        }

        $this->master($puskesmas->id);
        $this->call(PasienSeeder::class);
    }

    private function master(string $puskesmasId): void
    {
        Context::add('puskesmas_id', $puskesmasId);

        $gudang = Gudang::firstOrCreate(['kode' => 'GD01'], ['nama' => 'Gudang Obat Utama']);

        foreach ([['Poli Umum', 'A', '001'], ['Poli Gigi', 'B', '002'], ['KIA / KB', 'C', '003']] as [$nama, $awalan, $bpjs]) {
            Poli::firstOrCreate(['nama' => $nama], ['awalan' => $awalan, 'bpjs' => $bpjs, 'jenis' => 'Pelayanan', 'gudang_id' => $gudang->id]);
        }

        Tarif::firstOrCreate(['kode' => 'TRF01'], ['nama' => 'Pendaftaran', 'kategori' => 'Pendaftaran', 'sarana' => 5000, 'pelayanan' => 5000]);
        Obat::firstOrCreate(['kode' => 'OBT01'], [
            'nama' => 'Paracetamol 500 mg', 'sediaan' => 'Tablet', 'tipe' => 'Obat',
            'satuan_besar' => 'Box', 'isi' => 100, 'satuan_kecil' => 'Tablet', 'stok_minimum' => 200,
        ]);

        Context::forget('puskesmas_id');
    }
}
