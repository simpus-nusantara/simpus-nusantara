<?php

namespace Database\Seeders;

use App\Models\Gudang;
use App\Models\NomorUrut;
use App\Models\Obat;
use App\Models\Penerimaan;
use App\Models\PenerimaanItem;
use App\Models\User;
use App\Support\StokGudang;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

/** Data contoh penerimaan barang (hanya lingkungan local): php artisan db:seed --class=PenerimaanDummySeeder */
class PenerimaanDummySeeder extends Seeder
{
    private const JUMLAH = 100;

    public function run(): void
    {
        abort_unless(app()->environment('local', 'testing'), 403, 'Seeder contoh hanya untuk lingkungan local.');

        $user = User::query()->whereNotNull('puskesmas_id')->orderBy('created_at')->firstOrFail();
        Context::add('puskesmas_id', $user->puskesmas_id);

        $gudang = Gudang::query()->where('arsip', false)->get();
        $obat = Obat::query()->where('arsip', false)->get();
        abort_if($gudang->isEmpty() || $obat->isEmpty(), 422, 'Isi data gudang dan obat lebih dulu.');

        $sumber = [
            'pembelian' => ['PT Kimia Farma', 'PT Indofarma', 'PBF Mensa Binasukses', 'PT Enseval Putera', 'CV Medika Jaya'],
            'hibah_dinkes' => ['Dinas Kesehatan Kabupaten', 'Instalasi Farmasi Kabupaten'],
            'hibah_lain' => ['Yayasan Peduli Sehat', 'PT Bakti Sosial Farma'],
            'program' => ['Program Imunisasi Nasional', 'Program TB Nasional', 'Program KIA'],
            'lainnya' => ['Pengembalian dari unit', 'Penyesuaian administrasi'],
        ];

        for ($n = 0; $n < self::JUMLAH; $n++) {
            DB::transaction(function () use ($user, $gudang, $obat, $sumber) {
                $jenis = array_rand($sumber);
                $tanggal = now()->subDays(random_int(0, 365));
                $tujuan = $gudang->random();
                $header = Penerimaan::create([
                    'nomor' => sprintf('PB-%s-%04d', $tanggal->format('Y'), NomorUrut::ambil('penerimaan'.$tanggal->format('Y'))),
                    'tanggal' => $tanggal->toDateString(), 'jenis' => $jenis, 'gudang_id' => $tujuan->id,
                    'sumber' => $sumber[$jenis][array_rand($sumber[$jenis])],
                    'no_dokumen' => ($jenis === 'pembelian' ? 'FKT/' : 'BAST/').$tanggal->format('Ym').'/'.random_int(100, 999),
                    'catatan' => random_int(0, 3) === 0 ? 'Data contoh' : null, 'user_id' => $user->id,
                ]);

                foreach ($obat->random(min(random_int(1, 5), $obat->count())) as $o) {
                    $isiBesar = random_int(0, 1) === 1;
                    $jumlah = random_int(1, $isiBesar ? 10 : 300);
                    $kecil = $isiBesar ? $jumlah * max(1, (int) $o->isi) : $jumlah;
                    $batch = $o->tipe === 'Obat' || random_int(0, 1) ? strtoupper(fake()->bothify('B-####??')) : null;
                    $ed = $batch ? now()->addMonths(random_int(3, 36))->toDateString() : null;

                    PenerimaanItem::create([
                        'penerimaan_id' => $header->id, 'obat_id' => $o->id, 'jumlah' => $jumlah, 'satuan' => $isiBesar ? 'besar' : 'kecil',
                        'jumlah_kecil' => $kecil, 'batch' => $batch, 'kadaluarsa' => $ed, 'harga' => $jenis === 'pembelian' ? random_int(5, 500) * 100 : null,
                    ]);
                    StokGudang::masuk($tujuan->id, $o->id, $kecil, $batch, $ed);
                }
            });
        }
    }
}
