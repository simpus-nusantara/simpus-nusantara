<?php

namespace App\Models;

use App\Enums\TahapKunjungan;
use App\Jobs\KirimPcareJob;
use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu registrasi pasien pada satu hari. Punya satu catatan tanda vital dan satu atau lebih antrean poli.
 *
 * @property Carbon $tanggal
 * @property Pasien $pasien
 */
#[Table('registrasi')]
#[Fillable(['pasien_id', 'tanggal', 'no_registrasi', 'jaminan', 'pj_nama', 'pj_hubungan'])]
class Registrasi extends Model
{
    use BelongsToPuskesmas, HasUuids;

    /**
     * Daftarkan pasien ke satu atau lebih poli: satu nomor registrasi, satu nomor antrean per poli.
     *
     * @param  array{jaminan: string, keluhan?: ?string, pj_nama?: ?string, pj_hubungan?: ?string}  $data
     * @param  array<int, array{poli_id: string, nakes_id?: ?string}>  $items
     */
    public static function daftarkan(Pasien $pasien, string $tanggal, array $data, array $items, ?string $noBpjs = null, ?string $sumber = null): self
    {
        return DB::transaction(function () use ($pasien, $tanggal, $data, $items, $noBpjs, $sumber): self {
            // Penghitung diambil lebih dulu: barisnya terkunci, jadi pendaftaran ganda ikut antre.
            $registrasi = self::create([
                'pasien_id' => $pasien->getKey(),
                'tanggal' => $tanggal,
                'no_registrasi' => sprintf('REG-%s-%03d', str_replace('-', '', $tanggal), NomorUrut::ambil("registrasi:{$tanggal}")),
                'jaminan' => $data['jaminan'],
                'pj_nama' => $data['pj_nama'] ?? $pasien->nama,
                'pj_hubungan' => $data['pj_hubungan'] ?? 'Pasien Sendiri',
            ]);

            if ($noBpjs !== null) {
                $pasien->update(['no_bpjs' => $noBpjs]);
            }

            foreach ($items as $item) {
                $poli = Poli::findOrFail($item['poli_id']);
                $nomor = NomorUrut::ambil("antrean:{$poli->getKey()}:{$tanggal}");

                $ganda = $pasien->kunjungan()->where('poli_id', $poli->getKey())->where('tanggal', $tanggal)
                    ->whereNotIn('tahap', [TahapKunjungan::Selesai, TahapKunjungan::Batal, TahapKunjungan::TidakHadir])->exists();

                if ($ganda) {
                    throw ValidationException::withMessages(['items' => "Pasien sudah terdaftar di {$poli->getAttribute('nama')} pada tanggal tersebut."]);
                }

                $kunjungan = Kunjungan::create([
                    'registrasi_id' => $registrasi->getKey(),
                    'pasien_id' => $pasien->getKey(),
                    'poli_id' => $poli->getKey(),
                    'nakes_id' => $item['nakes_id'] ?? null,
                    'keluhan' => $data['keluhan'] ?? null,
                    'jaminan' => $registrasi->jaminan,
                    'tanggal' => $tanggal,
                    'no_antrean' => sprintf('%s-%03d', $poli->getAttribute('awalan'), $nomor),
                    'tahap' => TahapKunjungan::Terdaftar,
                    'pj_nama' => $registrasi->pj_nama,
                    'pj_hubungan' => $registrasi->pj_hubungan,
                ]);
                AuditLog::catat('buat', 'Kunjungan', (string) $kunjungan->getKey(), detail: array_filter(
                    ['no_registrasi' => $registrasi->no_registrasi, 'no_antrean' => $kunjungan->no_antrean, 'sumber' => $sumber]));
                KirimPcareJob::jadwalkan($kunjungan);
            }

            return $registrasi;
        }, 3);
    }

    /** @return BelongsTo<Pasien, $this> */
    public function pasien(): BelongsTo
    {
        return $this->belongsTo(Pasien::class);
    }

    /** @return HasMany<Kunjungan, $this> */
    public function antrean(): HasMany
    {
        return $this->hasMany(Kunjungan::class)->orderBy('no_antrean');
    }

    /** @return HasOne<Asesmen, $this> */
    public function asesmen(): HasOne
    {
        return $this->hasOne(Asesmen::class);
    }

    protected function casts(): array
    {
        return ['tanggal' => 'date:Y-m-d'];
    }
}
