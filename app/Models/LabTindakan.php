<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tindakan lab yang dipakai puskesmas: dipilih dari katalog atau ditambah manual. */
#[Table('lab_tindakan')]
#[Fillable(['katalog_kode', 'kode', 'nama', 'kelompok', 'spesimen', 'tarif', 'arsip'])]
class LabTindakan extends Model
{
    use BelongsToPuskesmas, HasUuids;

    /** @return BelongsTo<LabKatalog, $this> */
    public function katalog(): BelongsTo
    {
        return $this->belongsTo(LabKatalog::class, 'katalog_kode');
    }

    protected function casts(): array
    {
        return ['arsip' => 'boolean', 'tarif' => 'integer'];
    }
}
