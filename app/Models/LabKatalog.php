<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Katalog tindakan lab bersama semua puskesmas; hanya diubah lewat seeder. */
class LabKatalog extends Model
{
    protected $table = 'lab_katalog';

    protected $primaryKey = 'kode';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    /** @return HasMany<LabKatalogParameter, $this> */
    public function parameter(): HasMany
    {
        return $this->hasMany(LabKatalogParameter::class, 'katalog_kode')->orderBy('urut');
    }
}
