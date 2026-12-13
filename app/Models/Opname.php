<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Table('opname')]
#[Fillable(['nomor', 'tanggal', 'gudang_id', 'catatan', 'user_id'])]
class Opname extends Model
{
    use BelongsToPuskesmas, HasUuids;

    protected function casts(): array
    {
        return ['tanggal' => 'date'];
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

    /** @return HasMany<OpnameItem, $this> */
    public function item(): HasMany
    {
        return $this->hasMany(OpnameItem::class);
    }
}
