<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('nakes')]
#[Fillable(['nama', 'nik', 'profesi', 'str', 'str_exp', 'sip', 'kode_bpjs', 'ihs', 'poli_id', 'arsip'])]
class Nakes extends Model
{
    use BelongsToPuskesmas, HasUuids;

    /** @return HasMany<NakesJadwal, $this> */
    public function jadwal(): HasMany
    {
        return $this->hasMany(NakesJadwal::class);
    }

    protected function casts(): array
    {
        return ['arsip' => 'boolean'];
    }
}
