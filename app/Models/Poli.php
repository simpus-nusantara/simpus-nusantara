<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('poli')]
#[Fillable(['nama', 'awalan', 'bpjs', 'location_id', 'jenis', 'jenis_poli', 'gudang_id', 'arsip'])]
class Poli extends Model
{
    use BelongsToPuskesmas, HasUuids;

    /** Gudang obat yang melayani poli ini (dipakai farmasi dan pengiriman SatuSehat). @return BelongsTo<Gudang, $this> */
    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }

    protected function casts(): array
    {
        return ['arsip' => 'boolean'];
    }
}
