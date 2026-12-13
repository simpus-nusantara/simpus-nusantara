<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('penerimaan')]
#[Fillable(['nomor', 'tanggal', 'jenis', 'gudang_id', 'sumber', 'no_dokumen', 'catatan', 'user_id'])]
class Penerimaan extends Model
{
    use BelongsToPuskesmas, HasUuids;

    /** Jenis penerimaan: kunci => label. */
    public const JENIS = [
        'pembelian' => 'Pembelian',
        'hibah_dinkes' => 'Hibah / Droping Dinkes',
        'hibah_lain' => 'Hibah Pihak Lain',
        'program' => 'Bantuan Program',
        'lainnya' => 'Lainnya',
    ];

    protected function casts(): array
    {
        return ['tanggal' => 'date'];
    }

    public function jenisLabel(): string
    {
        return self::JENIS[$this->getAttribute('jenis')] ?? (string) $this->getAttribute('jenis');
    }

    /** @return BelongsTo<Gudang, $this> */
    public function gudang(): BelongsTo
    {
        return $this->belongsTo(Gudang::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<PenerimaanItem, $this> */
    public function item(): HasMany
    {
        return $this->hasMany(PenerimaanItem::class);
    }
}
