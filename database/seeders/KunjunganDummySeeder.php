<?php

namespace Database\Seeders;

use App\Enums\TahapKunjungan;
use App\Models\Asesmen;
use App\Models\Kunjungan;
use App\Models\Nakes;
use App\Models\NomorUrut;
use App\Models\Obat;
use App\Models\Pasien;
use App\Models\Pembayaran;
use App\Models\Pemeriksaan;
use App\Models\Poli;
use App\Models\Puskesmas;
use App\Models\Registrasi;
use App\Models\Tarif;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

/**
 * 100 kunjungan dummy hari ini dengan berbagai status (hanya untuk lingkungan local).
 *
 * Jalankan : php artisan db:seed --class=KunjunganDummySeeder
 * Hapus    : DUMMY_HAPUS=1 php artisan db:seed --class=KunjunganDummySeeder
 * Puskesmas: puskesmas dengan pasien terbanyak, atau DUMMY_PUSKESMAS="Nama Puskesmas".
 * Penanda  : nama penanggung jawab registrasi diakhiri " (dummy)".
 */
class KunjunganDummySeeder extends Seeder
{
    private const SEBARAN = [
        'online' => 8, 'terdaftar' => 12, 'asesmen' => 10, 'menunggu' => 14, 'dipanggil' => 6, 'diperiksa' => 10,
        'farmasi' => 10, 'kasir' => 10, 'selesai' => 14, 'tidak_hadir' => 3, 'batal' => 3,
    ];

    private const KELUHAN = ['demam sejak 2 hari', 'batuk pilek', 'sakit kepala', 'nyeri ulu hati', 'diare', 'nyeri sendi', 'gatal-gatal pada kulit', 'sesak napas', 'mual muntah', 'kontrol hipertensi', 'kontrol gula darah', 'sakit gigi', 'nyeri punggung', 'pusing berputar', 'batuk lebih dari 2 minggu'];

    private const ATURAN = ['3x1 sesudah makan', '2x1 sesudah makan', '3x1 sebelum makan', '1x1 malam hari', '3x1 bila perlu'];

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->warn('Seeder dummy dilewati: hanya untuk lingkungan local.');

            return;
        }

        $nama = env('DUMMY_PUSKESMAS');
        $puskesmas = $nama
            ? Puskesmas::where('nama', $nama)->firstOrFail()
            : Puskesmas::query()->withCount(['users'])->get()->sortByDesc(fn (Puskesmas $p) => DB::table('pasien')->where('puskesmas_id', $p->getKey())->count())->first();
        Context::add('puskesmas_id', $puskesmas->getKey());

        if (env('DUMMY_HAPUS')) {
            $this->hapus();

            return;
        }

        $pasien = Pasien::query()->where('arsip', false)->inRandomOrder()->limit(100)->get();
        $poli = Poli::query()->where('arsip', false)->where('jenis', 'Pelayanan')->where('jenis_poli', 'Poli Sakit')->where('nama', 'not like', '%Online%')->get();
        $nakes = Nakes::query()->where('arsip', false)->get();
        $tarif = Tarif::query()->where('arsip', false)->get()->filter(fn (Tarif $t) => (int) $t->sarana + (int) $t->pelayanan > 0)->values();
        $obat = Obat::query()->where('arsip', false)->get();
        $icd = DB::table('icd10')->inRandomOrder()->limit(60)->get(['kode', 'nama_id', 'nama_en']);

        if ($pasien->count() < 100 || $poli->isEmpty() || $nakes->isEmpty() || $tarif->isEmpty() || $obat->isEmpty()) {
            $this->command?->error('Data master belum cukup (pasien, poli sakit, nakes, tarif, obat).');

            return;
        }

        $tahap = collect(self::SEBARAN)->flatMap(fn (int $n, string $t) => array_fill(0, $n, $t))->shuffle()->values();
        $dibuat = 0;

        foreach ($pasien as $i => $p) {
            DB::transaction(function () use ($p, $tahap, $i, $poli, $nakes, $tarif, $obat, $icd): void {
                $this->satu($p, TahapKunjungan::from($tahap[$i]), $poli->random(), $nakes->random(), $tarif, $obat, $icd);
            });
            $dibuat++;
        }

        $this->command?->info("{$dibuat} kunjungan dummy dibuat di {$puskesmas->nama}: ".collect(self::SEBARAN)->map(fn ($n, $t) => "{$t} {$n}")->implode(', '));
    }

    private function satu(Pasien $p, TahapKunjungan $tahap, Poli $poli, Nakes $dokter, $tarif, $obat, $icd): void
    {
        $tanggal = today()->toDateString();
        $waktu = now()->subMinutes(random_int(5, 400));
        // Tahap kasir selalu penjamin Umum (hanya itu yang membayar); tahap lain mengikuti data pasien.
        $jaminan = $tahap === TahapKunjungan::Kasir ? 'Umum' : ($p->jaminan ?: 'Umum');

        $registrasi = Registrasi::create([
            'pasien_id' => $p->getKey(), 'tanggal' => $tanggal, 'jaminan' => $jaminan,
            'no_registrasi' => sprintf('REG-%s-%03d', str_replace('-', '', $tanggal), NomorUrut::ambil("registrasi:{$tanggal}")),
            'pj_nama' => $p->nama.' (dummy)', 'pj_hubungan' => 'Pasien Sendiri',
        ]);
        $kunjungan = Kunjungan::create([
            'registrasi_id' => $registrasi->getKey(), 'pasien_id' => $p->getKey(), 'poli_id' => $poli->getKey(),
            'nakes_id' => $tahap->value === 'online' || $tahap->value === 'terdaftar' ? null : $dokter->getKey(),
            'keluhan' => self::KELUHAN[array_rand(self::KELUHAN)], 'jaminan' => $jaminan, 'tanggal' => $tanggal,
            'no_antrean' => sprintf('%s-%03d', $poli->awalan, NomorUrut::ambil("antrean:{$poli->getKey()}:{$tanggal}")),
            'tahap' => $tahap, 'pj_nama' => $p->nama.' (dummy)', 'pj_hubungan' => 'Pasien Sendiri',
            'dipanggil_at' => in_array($tahap, [TahapKunjungan::Dipanggil, TahapKunjungan::Diperiksa, TahapKunjungan::Farmasi, TahapKunjungan::Kasir, TahapKunjungan::Selesai], true) ? $waktu : null,
        ]);
        DB::table('kunjungan')->where('id', $kunjungan->getKey())->update(['created_at' => $waktu->copy()->subMinutes(random_int(10, 60)), 'updated_at' => $waktu]);

        // Asesmen (TTV) sudah ada sejak tahap menunggu dokter.
        if (in_array($tahap, [TahapKunjungan::Menunggu, TahapKunjungan::Dipanggil, TahapKunjungan::Diperiksa, TahapKunjungan::Farmasi, TahapKunjungan::Kasir, TahapKunjungan::Selesai], true)) {
            Asesmen::create([
                'registrasi_id' => $registrasi->getKey(), 'pasien_id' => $p->getKey(), 'suhu' => number_format(random_int(360, 391) / 10, 1), 'kesadaran' => 'Compos mentis',
                'tinggi_badan' => random_int(150, 180), 'berat_badan' => random_int(45, 90), 'sistole' => random_int(100, 150), 'diastole' => random_int(60, 95),
                'respiratory_rate' => random_int(16, 24), 'heart_rate' => random_int(60, 100),
            ]);
        }

        if (! in_array($tahap, [TahapKunjungan::Diperiksa, TahapKunjungan::Farmasi, TahapKunjungan::Kasir, TahapKunjungan::Selesai], true)) {
            return;
        }

        $selesai = $tahap !== TahapKunjungan::Diperiksa;
        $punyaResep = $tahap === TahapKunjungan::Farmasi || ($selesai && random_int(0, 1) === 1);
        $diagnosa = $icd->random(random_int(1, 2))->values()->map(fn ($d, int $n) => ['kode' => $d->kode, 'nama' => $d->nama_id ?: $d->nama_en, 'jenis' => $n === 0 ? 'Primer' : 'Sekunder'])->all();
        $tindakan = $tahap === TahapKunjungan::Selesai && $jaminan === 'BPJS' && random_int(0, 1) === 0 ? [] : $tarif->random(random_int(1, 2))->map(fn (Tarif $t) => [
            'kode' => $t->kode, 'nama' => $t->nama, 'tarif' => (int) $t->sarana + (int) $t->pelayanan, 'qty' => random_int(1, 2),
        ])->values()->all();
        $resep = $punyaResep ? $obat->random(min($obat->count(), random_int(1, 3)))->map(fn (Obat $o) => [
            'obat_id' => $o->getKey(), 'kode' => $o->kode, 'nama' => $o->nama, 'qty' => random_int(5, 20), 'aturan' => self::ATURAN[array_rand(self::ATURAN)],
        ])->values()->all() : [];

        $pemeriksaan = Pemeriksaan::create([
            'kunjungan_id' => $kunjungan->getKey(), 'pasien_id' => $p->getKey(), 'keluhan_utama' => $kunjungan->keluhan,
            'diagnosa' => $diagnosa, 'tindakan' => $tindakan, 'resep' => $resep, 'lab_order' => null,
            'terkunci' => $selesai, 'status_pulang' => $selesai ? 'Berobat Jalan' : null, 'pemberi_layanan_id' => $selesai ? $dokter->getKey() : null,
            'prognosa' => $selesai ? 'Sanam (Sembuh)' : null, 'pulang_at' => $selesai ? $waktu : null,
            // Obat sudah diserahkan bila resep ada dan kunjungan telah lewat farmasi.
            'obat_diserahkan_at' => $punyaResep && in_array($tahap, [TahapKunjungan::Kasir, TahapKunjungan::Selesai], true) ? $waktu : null,
        ]);

        // Selesai berpenjamin Umum dengan tagihan sudah dibayar di kasir.
        if ($tahap === TahapKunjungan::Selesai && $jaminan === 'Umum' && ($total = $pemeriksaan->tagihan()) > 0) {
            $metode = Pembayaran::METODE[array_rand(Pembayaran::METODE)];
            $dibayar = $metode === 'Tunai' ? (int) (ceil($total / 10000) * 10000) : $total;
            Pembayaran::create([
                'kunjungan_id' => $kunjungan->getKey(), 'pasien_id' => $p->getKey(), 'total' => $total, 'metode' => $metode, 'dibayar' => $dibayar, 'kembalian' => $dibayar - $total,
                'no_kwitansi' => sprintf('KW-%s-%03d', str_replace('-', '', $tanggal), NomorUrut::ambil("kwitansi:{$tanggal}")),
                'rincian' => $pemeriksaan->rincianTagihan(), 'kasir' => 'Kasir (dummy)', 'dibayar_at' => $waktu,
            ]);
        }
    }

    private function hapus(): void
    {
        DB::transaction(function (): void {
            $reg = Registrasi::query()->where('pj_nama', 'like', '% (dummy)')->pluck('id');
            $kun = Kunjungan::query()->whereIn('registrasi_id', $reg)->pluck('id');
            Pembayaran::query()->whereIn('kunjungan_id', $kun)->delete();
            Pemeriksaan::query()->whereIn('kunjungan_id', $kun)->delete();
            Asesmen::query()->whereIn('registrasi_id', $reg)->delete();
            Kunjungan::query()->whereIn('id', $kun)->delete();
            Registrasi::query()->whereIn('id', $reg)->delete();
            $this->command?->info("{$kun->count()} kunjungan dummy dihapus.");
        });
    }
}
