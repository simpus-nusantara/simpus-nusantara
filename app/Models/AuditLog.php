<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('audit_log')]
#[Fillable(['puskesmas_id', 'user_id', 'aksi', 'entitas', 'entitas_id', 'detail', 'ip'])]
class AuditLog extends Model
{
    use BelongsToPuskesmas;

    public $timestamps = false;

    /** kode aksi => [label, warna badge] */
    public const AKSI = [
        'login' => ['Masuk', 'g'],
        'login_gagal' => ['Gagal masuk', 'r'],
        'akun_terkunci' => ['Akun terkunci', 'r'],
        'logout' => ['Keluar', 'n'],
        'minta_reset_password' => ['Minta reset password', 'o'],
        'lihat' => ['Lihat', 'n'],
        'buat' => ['Buat', 'g'],
        'ubah' => ['Ubah', 'b'],
        'arsip' => ['Arsipkan', 'o'],
        'pulihkan' => ['Pulihkan', 'g'],
        'hapus' => ['Hapus', 'r'],
        'kunci' => ['Kunci', 't'],
        'addendum' => ['Addendum', 'o'],
    ];

    /**
     * Catat peristiwa. Panggil di dalam transaksi yang sama dengan perubahan datanya.
     *
     * @param  array<string, mixed>|null  $detail
     */
    public static function catat(string $aksi, string $entitas, ?string $entitasId = null, ?User $user = null, ?array $detail = null): void
    {
        $user ??= auth()->user();

        static::create([
            'puskesmas_id' => $user?->puskesmas_id,
            'user_id' => $user?->id,
            'aksi' => $aksi,
            'entitas' => $entitas,
            'entitas_id' => $entitasId,
            'detail' => $detail,
            'ip' => request()->ip(),
        ]);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return ['waktu' => 'datetime', 'detail' => 'array'];
    }
}
