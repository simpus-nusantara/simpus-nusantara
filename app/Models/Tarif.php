<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Table('tarif')]
#[Fillable(['kode', 'icd9', 'nama', 'kategori', 'sarana', 'pelayanan', 'tarif', 'arsip'])]
class Tarif extends Model
{
    use BelongsToPuskesmas, HasUuids;

    /**
     * Di layar tarif adalah satu angka; rincian jasa dipertahankan bila totalnya tidak berubah.
     *
     * @return Attribute<int, int>
     */
    protected function tarif(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value, array $attributes) => (int) ($attributes['sarana'] ?? 0) + (int) ($attributes['pelayanan'] ?? 0),
            set: fn (mixed $value, array $attributes) => (int) $value === (int) ($attributes['sarana'] ?? 0) + (int) ($attributes['pelayanan'] ?? 0) && isset($attributes['sarana'])
                ? []
                : ['sarana' => (int) $value, 'pelayanan' => 0],
        );
    }

    protected function casts(): array
    {
        return ['arsip' => 'boolean'];
    }
}
