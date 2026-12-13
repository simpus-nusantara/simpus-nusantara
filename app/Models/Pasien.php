<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $tgl_lahir
 * @property bool $arsip
 */
#[Table('pasien')]
#[Fillable(['no_rm', 'nik', 'no_kk', 'hubungan_keluarga', 'no_bpjs', 'ihs', 'nama', 'jk', 'tempat_lahir', 'tgl_lahir', 'gol_darah',
    'alamat', 'rt', 'rw', 'wilayah_kode', 'telepon', 'jaminan', 'alergi', 'arsip'])]
class Pasien extends Model
{
    use BelongsToPuskesmas, HasUuids;

    /** @return HasMany<Kunjungan, $this> */
    public function kunjungan(): HasMany
    {
        return $this->hasMany(Kunjungan::class);
    }

    /**
     * Cari berdasarkan nama, No. RM, NIK, No. BPJS, atau tanggal lahir (dd-mm-yyyy).
     *
     * @param  Builder<Pasien>  $query
     */
    public function scopeCari(Builder $query, string $q): void
    {
        $kata = addcslashes($q, '%_\\');

        $query->where(function (Builder $w) use ($q, $kata) {
            $w->where('nama', 'like', "%{$kata}%")
                ->orWhere('no_rm', 'like', "%{$kata}%")
                ->orWhere('nik', 'like', "{$kata}%")
                ->orWhere('no_bpjs', 'like', "{$kata}%");

            if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $q, $m)) {
                $w->orWhere('tgl_lahir', "{$m[3]}-{$m[2]}-{$m[1]}");
            }
        });
    }

    protected function casts(): array
    {
        return ['tgl_lahir' => 'date', 'arsip' => 'boolean'];
    }
}
