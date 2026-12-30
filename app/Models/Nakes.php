<?php

namespace App\Models;

use App\Enums\Peran;
use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $nama
 * @property string|null $kode_bpjs
 * @property string|null $icare_username
 * @property string|null $icare_password
 * @property string|null $email email akun login yang tertaut
 * @property User|null $user
 * @property bool $arsip
 */
#[Table('nakes')]
#[Hidden(['icare_password'])]
#[Fillable(['nama', 'nik', 'profesi', 'str', 'str_exp', 'sip', 'sip_mulai', 'sip_akhir', 'icare_username', 'icare_password', 'kode_bpjs', 'ihs', 'poli_id', 'arsip'])]
class Nakes extends Model
{
    use BelongsToPuskesmas, HasUuids;

    /** Akun login ikut nonaktif saat nakes dinonaktifkan atau dihapus. Akun Admin tidak disentuh. */
    protected static function booted(): void
    {
        $atur = function (self $nakes, bool $aktif): void {
            if ($nakes->user && $nakes->user->peran !== Peran::Admin) {
                $nakes->user->update(['aktif' => $aktif]);
            }
        };

        static::updated(fn (self $nakes) => $nakes->wasChanged('arsip') ? $atur($nakes, ! $nakes->arsip) : null);
        static::deleted(fn (self $nakes) => $atur($nakes, false));
    }

    /** Data tenaga kesehatan yang tertaut ke akun ini. */
    public static function milik(User $user): ?self
    {
        return self::where('user_id', $user->getKey())->where('arsip', false)->first();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Attribute<string|null, never> */
    protected function email(): Attribute
    {
        return Attribute::get(fn () => $this->user?->email);
    }

    /** @return HasMany<NakesJadwal, $this> */
    public function jadwal(): HasMany
    {
        return $this->hasMany(NakesJadwal::class);
    }

    protected function casts(): array
    {
        return ['arsip' => 'boolean', 'icare_password' => 'encrypted'];
    }
}
