<?php

namespace Database\Seeders;

use App\Models\NomorUrut;
use App\Models\Pasien;
use App\Models\Puskesmas;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

/** 700 pasien contoh untuk pengembangan. Aman dijalankan ulang: hanya menambah sampai jumlahnya tercapai. */
class PasienSeeder extends Seeder
{
    private const JUMLAH = 700;

    public function run(): void
    {
        $puskesmasId = User::withoutGlobalScopes()->where('email', 'admin@simpus.test')->value('puskesmas_id') ?? Puskesmas::query()->value('id');

        if (! $puskesmasId) {
            $this->command?->warn('Belum ada puskesmas; jalankan DatabaseSeeder terlebih dahulu.');

            return;
        }

        Context::add('puskesmas_id', $puskesmasId);
        $faker = fake('id_ID');
        $faker->seed(20261209);

        $kurang = self::JUMLAH - Pasien::where('alamat', 'like', '%(contoh)')->count();
        // Hanya 25 desa dipakai bersama agar pasien terkelompok seperti wilayah kerja puskesmas.
        $desa = DB::table('wilayah')->where('level', 4)->inRandomOrder()->limit(25)->pluck('kode');
        $nikAda = Pasien::query()->pluck('nik')->flip()->all();
        $hubungan = ['Kepala Keluarga', 'Istri', 'Suami', 'Anak', 'Anak', 'Lainnya'];

        DB::transaction(function () use ($kurang, $faker, $desa, $hubungan, &$nikAda) {
            $kk = null;

            for ($i = 0; $i < $kurang; $i++) {
                $jk = $faker->randomElement(['L', 'P']);
                $lahir = $faker->dateTimeBetween('-85 years', '-1 month');
                $kode = (string) $desa->random();

                do {
                    // NIK: 6 digit wilayah + tanggal lahir (perempuan +40 pada tanggal) + 4 digit urut acak.
                    $hari = (int) $lahir->format('d') + ($jk === 'P' ? 40 : 0);
                    $nik = substr($kode, 0, 6).sprintf('%02d', $hari).$lahir->format('my').$faker->numerify('####');
                } while (isset($nikAda[$nik]));
                $nikAda[$nik] = true;

                if ($i % 4 === 0 || $kk === null) {
                    $kk = substr($kode, 0, 6).$faker->numerify('##########');
                }

                $bpjs = $faker->boolean(60) ? $faker->numerify('000#########') : null;

                Pasien::create([
                    'no_rm' => sprintf('RM-%06d', NomorUrut::ambil('rm')),
                    'nik' => $nik,
                    'no_kk' => $kk,
                    'hubungan_keluarga' => $faker->randomElement($hubungan),
                    'no_bpjs' => $bpjs,
                    'nama' => $faker->name($jk === 'L' ? 'male' : 'female'),
                    'jk' => $jk,
                    'tempat_lahir' => $faker->city(),
                    'tgl_lahir' => $lahir->format('Y-m-d'),
                    'gol_darah' => $faker->randomElement(['A', 'B', 'AB', 'O', null]),
                    'alamat' => $faker->streetName().' No. '.$faker->numberBetween(1, 120).' (contoh)',
                    'rt' => $faker->numerify('00#'),
                    'rw' => $faker->numerify('00#'),
                    'wilayah_kode' => $kode,
                    'telepon' => $faker->boolean(70) ? '08'.$faker->numerify('##########') : null,
                    'jaminan' => $bpjs ? 'BPJS' : 'Umum',
                    'alergi' => $faker->boolean(8) ? $faker->randomElement(['Amoxicillin', 'Paracetamol', 'Seafood', 'Debu']) : null,
                ]);
            }
        });

        $this->command?->info("Pasien contoh ditambahkan: {$kurang}.");
    }
}
