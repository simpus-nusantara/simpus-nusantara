<?php

namespace App\Models\Concerns;

use App\Models\Puskesmas;
use App\Models\Scopes\PuskesmasScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Context;

/** Pasang di setiap model data operasional. */
trait BelongsToPuskesmas
{
    public static function bootBelongsToPuskesmas(): void
    {
        static::addGlobalScope(new PuskesmasScope);

        static::creating(function (Model $model) {
            // Puskesmas aktif selalu menang atas nilai kiriman.
            if (Context::has('puskesmas_id')) {
                $model->setAttribute('puskesmas_id', Context::get('puskesmas_id'));
            }
        });
    }

    /** @return BelongsTo<Puskesmas, $this> */
    public function puskesmas(): BelongsTo
    {
        return $this->belongsTo(Puskesmas::class);
    }
}
