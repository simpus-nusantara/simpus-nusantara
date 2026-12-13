<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Context;

/** @implements Scope<Model> */
class PuskesmasScope implements Scope
{
    /** @param Builder<covariant Model> $builder */
    public function apply(Builder $builder, Model $model): void
    {
        $id = Context::get('puskesmas_id');

        // Tanpa puskesmas aktif tidak ada baris yang keluar, bukan semua baris.
        $id === null
            ? $builder->whereRaw('1 = 0')
            : $builder->where($model->qualifyColumn('puskesmas_id'), $id);
    }
}
