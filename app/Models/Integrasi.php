<?php

namespace App\Models;

use App\Models\Concerns\BelongsToPuskesmas;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $jenis
 * @property array<string, string> $pengaturan
 * @property array<string, string>|null $rahasia
 */
#[Table('integrasi')]
#[Fillable(['jenis', 'pengaturan', 'rahasia'])]
#[Hidden(['rahasia'])]
class Integrasi extends Model
{
    use BelongsToPuskesmas, HasUuids;

    /**
     * Isian tiap integrasi. `id` adalah pengenal faskes yang wajib bila status Aktif.
     */
    public const SPEC = [
        'bpjs' => [
            'nama' => 'BPJS',
            'judul' => 'Bridging BPJS Kesehatan',
            'status' => 'Status bridging BPJS',
            'environment' => ['Development', 'Production'],
            'id' => ['kode_ppk', 'Kode PPK', 'mis. 0499B001'],
            'rahasia' => [
                'const_id' => ['Const ID', 'Cons ID dari BPJS'],
                'user_key_pcare' => ['User key PCare', 'User key layanan PCare'],
                'user_key_antrol' => ['User key Antrol', 'User key layanan Antrean FKTP'],
                'secret_key' => ['Secret key', 'Secret key BPJS'],
                'username_pcare' => ['Username PCare', 'Username akun PCare'],
                'password_pcare' => ['Password PCare', 'Password akun PCare'],
                'mjkn_password' => ['Password Mobile JKN', 'Password yang didaftarkan ke BPJS untuk layanan antrean Mobile JKN'],
            ],
            // Boleh kosong saat Aktif: hanya perlu bila puskesmas menerima antrean dari Mobile JKN.
            'opsional' => ['mjkn_password'],
            // Isian teks (bukan rahasia) selain kode PPK.
            'tambahan' => ['mjkn_username' => ['Username Mobile JKN', 'Username yang didaftarkan ke BPJS']],
        ],
        'satusehat' => [
            'nama' => 'SatuSehat',
            'judul' => 'Integrasi SatuSehat',
            'status' => 'Status integrasi',
            'environment' => ['Development', 'Staging', 'Production'],
            'id' => ['organization_id', 'Organization ID', 'mis. 100117168'],
            'rahasia' => [
                'client_id' => ['Client ID', 'Client ID dari portal SatuSehat'],
                'secret_key' => ['Secret key', 'Client secret dari portal SatuSehat'],
            ],
        ],
    ];

    /** Penanda rahasia yang sudah tersimpan; bila terkirim apa adanya, nilai lama dipertahankan. */
    public const MASK = '••••••••••';

    public static function untuk(string $jenis): self
    {
        return static::firstOrNew(['jenis' => $jenis], ['pengaturan' => [
            'status' => 'Nonaktif', 'environment' => 'Development', self::SPEC[$jenis]['id'][0] => '',
        ]]);
    }

    protected function casts(): array
    {
        return ['pengaturan' => 'array', 'rahasia' => 'encrypted:array'];
    }
}
