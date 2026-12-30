<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Puskesmas;
use App\Models\Registrasi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Menyesuaikan data lama satu puskesmas ke aturan nomor yang berlaku: No. RM tanpa awalan "RM-",
 * dan nomor registrasi RJ/RI/IG + yymmdd + 4 angka. Aman dijalankan berulang.
 */
class RapikanNomor extends Command
{
    protected $signature = 'simpus:rapikan-nomor {puskesmas : Nama puskesmas} {--terapkan : Simpan perubahan; tanpa ini hanya simulasi}';

    protected $description = 'Ubah No. RM dan nomor registrasi lama ke format baru';

    public function handle(): int
    {
        $puskesmas = Puskesmas::where('nama', $this->argument('puskesmas'))->get();
        if ($puskesmas->count() !== 1) {
            $this->error('Puskesmas tidak ditemukan, atau namanya dipakai lebih dari satu.');

            return self::FAILURE;
        }
        $id = $puskesmas->first()->getKey();
        Context::add('puskesmas_id', $id);

        DB::beginTransaction();
        $peta = [];

        $rm = DB::table('pasien')->where('puskesmas_id', $id)->where('no_rm', 'like', 'RM-%')->orderBy('no_rm')->get(['id', 'no_rm']);
        foreach ($rm as $p) {
            $baru = substr($p->no_rm, 3);
            if (DB::table('pasien')->where('puskesmas_id', $id)->where('no_rm', $baru)->exists()) {
                DB::rollBack();
                $this->error("No. RM {$baru} sudah dipakai pasien lain. Tidak ada yang diubah.");

                return self::FAILURE;
            }
            DB::table('pasien')->where('id', $p->id)->update(['no_rm' => $baru]);
            $peta[] = ['pasien', $p->id, $p->no_rm, $baru];
        }

        $lama = Registrasi::with('antrean.poli')->where('no_registrasi', 'like', 'REG-%')->orderBy('tanggal')->orderBy('created_at')->orderBy('no_registrasi')->get();
        foreach ($lama as $r) {
            $baru = Registrasi::nomorBaru($r->tanggal->toDateString(), $r->antrean->map(fn ($k) => $k->poli->nama)->all());
            DB::table('registrasi')->where('id', $r->getKey())->update(['no_registrasi' => $baru]);
            $peta[] = ['registrasi', $r->getKey(), $r->no_registrasi, $baru];
        }

        $this->info("No. RM: {$rm->count()} diubah. Nomor registrasi: {$lama->count()} diubah.");
        foreach (array_slice($peta, 0, 2) + [] as [$tabel, , $dari, $ke]) {
            $this->line("  {$tabel}: {$dari} -> {$ke}");
        }
        if ($lama->isNotEmpty()) {
            $contoh = end($peta);
            $this->line("  {$contoh[0]}: {$contoh[2]} -> {$contoh[3]}");
        }

        if (! $this->option('terapkan') || $peta === []) {
            DB::rollBack();
            $this->warn('Simulasi: tidak ada yang disimpan. Tambahkan --terapkan untuk menyimpan.');

            return self::SUCCESS;
        }

        // Daftar nomor lama -> baru disimpan agar perubahan bisa ditelusuri atau dikembalikan.
        $berkas = 'rapikan-nomor/'.$id.'-'.now()->format('Ymd-His').'.csv';
        Storage::disk('local')->put($berkas, "tabel,id,lama,baru\n".implode("\n", array_map(fn (array $b) => implode(',', $b), $peta))."\n");
        AuditLog::catat('ubah', 'Penomoran', detail: ['no_rm' => $rm->count(), 'no_registrasi' => $lama->count(), 'berkas' => $berkas]);
        DB::commit();
        $this->info('Disimpan. Daftar nomor lama: '.Storage::disk('local')->path($berkas));

        return self::SUCCESS;
    }
}
