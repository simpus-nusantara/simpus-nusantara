<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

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
