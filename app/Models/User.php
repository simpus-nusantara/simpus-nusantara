<?php

namespace App\Models;

use App\Enums\Peran;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property Peran $peran
 * @property bool $aktif
 * @property int $gagal_login
 * @property Carbon|null $terkunci_sampai
 * @property Carbon|null $login_terakhir
 * @property Puskesmas $puskesmas
 */
#[Fillable(['puskesmas_id', 'username', 'email', 'nama', 'password', 'peran', 'aktif'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = ['aktif' => true, 'gagal_login' => 0];

    /** @return BelongsTo<Puskesmas, $this> */
    public function puskesmas(): BelongsTo
    {
        return $this->belongsTo(Puskesmas::class);
    }

    public function inisial(): string
    {
        $nama = preg_replace('/^(dr|drg|apt|bd|ns)\.?\s+/i', '', $this->nama);

        return Str::upper(collect(preg_split('/\s+/', trim((string) $nama)) ?: [])
            ->take(2)->map(fn (string $kata) => Str::substr($kata, 0, 1))->implode(''));
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'peran' => Peran::class,
            'aktif' => 'boolean',
            'terkunci_sampai' => 'datetime',
            'login_terakhir' => 'datetime',
        ];
    }
}
