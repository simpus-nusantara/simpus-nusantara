<?php

namespace App\Http\Controllers\Master;

use App\Enums\Peran;
use App\Http\Requests\MasterRequest;
use App\Http\Requests\PasienRequest;
use App\Models\AuditLog;
use App\Models\Integrasi;
use App\Models\Kunjungan;
use App\Models\Nakes;
use App\Models\User;
use App\SatuSehat\Praktisi as Practitioner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class NakesController extends MasterController
{
    public const SLUG = 'nakes';

    public const JUDUL = 'Tenaga Kesehatan';

    protected const HALAMAN = 'Tenaga Kesehatan';

    protected const KELAS = Nakes::class;

    public const EKSPOR = true;

    protected const REFERENSI = 'Dokter';

    protected const UNIK = ['nik', 'str', 'kode_bpjs'];

    protected const GRID = 'grid-cols-[44px_minmax(0,1.6fr)_170px_140px_120px_150px_90px_280px]';

    protected const ARSIP_KATA = 'Nonaktif';

    protected const ARSIP_AKSI = 'Nonaktifkan';

    protected const CATATAN = 'Tenaga kesehatan yang sudah tercatat pada kunjungan tidak bisa dihapus, hanya dinonaktifkan.';

    private const PROFESI = ['Dokter Umum', 'Dokter Gigi', 'Bidan', 'Perawat', 'Apoteker', 'Analis Lab'];

    public function kolom(): array
    {
        $id = request()->route('id');
        $akun = $id ? Nakes::find($id)?->user : null;
        $lama = $akun ? null : $this->akunBisaDitautkan(request()->input('email'));

        return [
            'nama' => ['label' => 'Nama Lengkap & Gelar', 'full' => true, 'ph' => 'mis. dr. Rina Kusuma', 'rules' => ['required', 'string', 'max:120']],
            'nik' => ['label' => 'NIK', 'ph' => '16 digit angka', 'rules' => ['nullable', 'digits:16']],
            'kode_bpjs' => ['label' => 'Kode BPJS', 'ph' => 'mis. 12345 (kode dokter/nakes BPJS)', 'rules' => ['nullable', 'string', 'max:20']],
            'profesi' => $this->pilihan('Profesi', self::PROFESI),
            'str' => ['label' => 'No. STR', 'ph' => 'opsional', 'rules' => ['nullable', 'string', 'max:40']],
            'str_exp' => ['label' => 'Masa Berlaku STR', 'type' => 'date', 'rules' => ['nullable', 'date_format:Y-m-d']],
            'sip' => ['label' => 'No. SIP', 'full' => true, 'ph' => 'opsional', 'rules' => ['nullable', 'string', 'max:40']],
            'sip_mulai' => ['label' => 'Tanggal Mulai SIP', 'type' => 'date', 'rules' => ['nullable', 'date_format:Y-m-d']],
            'sip_akhir' => ['label' => 'Tanggal Berakhir SIP', 'type' => 'date', 'rules' => ['nullable', 'date_format:Y-m-d', ...(request()->filled('sip_mulai') ? ['after_or_equal:sip_mulai'] : [])]],
            'icare_username' => ['label' => 'Username i-Care', 'ph' => 'opsional', 'autocomplete' => 'off', 'rules' => ['nullable', 'string', 'max:100']],
            'icare_password' => ['label' => 'Password i-Care', 'type' => 'password', 'lihat' => 'master.nakes.sandi', 'ph' => 'opsional', 'rules' => ['nullable', 'string', 'max:100']],
            'email' => ['label' => 'Email (untuk login)', 'type' => 'email', 'ph' => 'nama@puskesmas.go.id', 'autocomplete' => 'off',
                'rules' => [$akun ? 'required' : 'nullable', 'required_with:password', 'email', 'max:255', Rule::unique('users', 'email')->ignore(($akun ?? $lama)?->getKey())]],
            'password' => ['label' => 'Password Login', 'type' => 'password', 'mata' => true, 'ph' => 'min. 6 karakter',
                'rules' => ['nullable', ...($akun || $lama ? [] : ['required_with:email']), 'string', 'min:6', 'max:128']],
        ];
    }

    protected function tabel(): array
    {
        return [
            'nama' => ['label' => 'Nama', 'urut' => 'nama'],
            'nik' => ['label' => 'NIK', 'urut' => 'nik'],
            'profesi' => ['label' => 'Profesi', 'urut' => 'profesi'],
            'kode_bpjs' => ['label' => 'Kode BPJS', 'urut' => 'kode_bpjs'],
            'ihs' => ['label' => 'IHS SatuSehat', 'urut' => 'ihs'],
            '_status' => $this->statusKolom(),
        ];
    }

    /** Password i-Care tersimpan, diambil hanya saat tombol mata diklik dan selalu tercatat. */
    public function sandi(string $id): JsonResponse
    {
        $nilai = Nakes::findOrFail($id)->icare_password;
        abort_if($nilai === null, 404);
        AuditLog::catat('lihat', static::JUDUL, $id, detail: ['rahasia' => 'icare_password']);

        return response()->json(['nilai' => $nilai])->header('Cache-Control', 'no-store');
    }

    /** Ambil nomor IHS (ID Practitioner) semua nakes aktif ber-NIK dari SatuSehat. */
    public function sinkronSatuSehat(): RedirectResponse
    {
        $integrasi = Integrasi::untuk('satusehat');

        if (! $integrasi->exists || ($integrasi->pengaturan['status'] ?? '') !== 'Aktif') {
            return back()->with('galat', 'Status SatuSehat masih Nonaktif. Aktifkan di Konfigurasi → Pengaturan → SatuSehat.');
        }

        $nakes = Nakes::where('arsip', false)->whereNotNull('nik')->where('nik', '!=', PasienRequest::TANPA_IDENTITAS)->get();
        $tanpaNik = Nakes::where('arsip', false)->where(fn ($w) => $w->whereNull('nik')->orWhere('nik', PasienRequest::TANPA_IDENTITAS))->count();
        $hasil = Practitioner::ihsDariNik($integrasi, $nakes->pluck('nik')->unique()->values()->all());

        if (isset($hasil['galat'])) {
            return back()->with('galat', 'Sinkronisasi SatuSehat gagal: '.$hasil['galat']);
        }

        $ditemukan = 0;
        DB::transaction(function () use ($nakes, $hasil, &$ditemukan) {
            foreach ($nakes as $n) {
                $ihs = $hasil['ihs'][$n->getAttribute('nik')] ?? null;

                if ($ihs !== null) {
                    $ditemukan++;
                    $n->getAttribute('ihs') !== $ihs && $n->update(['ihs' => $ihs]);
                }
            }
            AuditLog::catat('ubah', 'Nakes', 'ihs', detail: ['sinkron_satusehat' => $ditemukan]);
        });

        $tidak = $nakes->count() - $ditemukan;

        return back()->with('status', "IHS SatuSehat: {$ditemukan} nakes terhubung".($tidak ? ", {$tidak} tidak ditemukan" : '').($tanpaNik ? ", {$tanpaNik} belum punya NIK" : '').'.');
    }

    /** @return array{0: string, 1: array<string, string>} */
    protected function tab(): array
    {
        return ['profesi', array_combine(self::PROFESI, self::PROFESI)];
    }

    /** @return array{0: string, 1: string} */
    protected function tautan(Model $baris): array
    {
        return ['Jadwal', route('master.nakes.jadwal', $baris->getKey())];
    }

    /** Tanpa username, password i-Care lama tidak ada gunanya disimpan. */
    protected function isian(MasterRequest $request): array
    {
        $isian = Arr::except(parent::isian($request), ['email', 'password']);

        return array_key_exists('icare_username', $isian) && $isian['icare_username'] === null
            ? [...$isian, 'icare_password' => null]
            : $isian;
    }

    /** Buat atau perbarui akun login milik nakes ini. Peran hanya ditentukan saat akun dibuat. */
    protected function sesudahSimpan(Model $baris, MasterRequest $request): void
    {
        /** @var Nakes $baris */
        $email = $request->validated('email');
        $password = $request->validated('password');

        if ($email === null) {
            return;
        }

        if ($akun = $baris->user) {
            $akun->update(['nama' => $baris->nama, 'email' => $email, ...($password ? ['password' => $password] : [])]);
            $akun->wasChanged(['email', 'password']) && AuditLog::catat('ubah', 'Pengguna', $akun->username);

            return;
        }

        if ($akun = $this->akunBisaDitautkan($email)) {
            $password && $akun->update(['password' => $password]);
            $baris->user()->associate($akun)->save();
            AuditLog::catat('ubah', 'Pengguna', $akun->username, detail: ['aksi' => 'ditautkan ke tenaga kesehatan']);

            return;
        }

        $akun = User::create([
            'puskesmas_id' => $request->user()?->puskesmas_id,
            'username' => $this->usernameBaru($email),
            'nama' => $baris->nama,
            'email' => $email,
            'password' => $password,
            'peran' => match ($baris->getAttribute('profesi')) {
                'Bidan', 'Perawat' => Peran::Perawat,
                'Apoteker' => Peran::Apotek,
                'Analis Lab' => Peran::Lab,
                default => Peran::Dokter,
            },
            'aktif' => ! $baris->arsip,
        ]);
        $baris->user()->associate($akun)->save();
        AuditLog::catat('buat', 'Pengguna', $akun->username);
    }

    /** Akun puskesmas ini yang belum tertaut ke nakes mana pun. Akun Admin tidak bisa diambil alih dari sini. */
    private function akunBisaDitautkan(mixed $email): ?User
    {
        return is_string($email) && $email !== ''
            ? User::where('email', $email)->where('puskesmas_id', auth()->user()?->puskesmas_id)->where('peran', '!=', Peran::Admin)
                ->whereNotIn('id', Nakes::whereNotNull('user_id')->select('user_id'))->first()
            : null;
    }

    private function usernameBaru(string $email): string
    {
        $dasar = Str::of($email)->before('@')->lower()->replaceMatches('/[^a-z0-9._-]/', '')->substr(0, 28)->toString();
        $dasar = strlen($dasar) < 3 ? 'nakes'.$dasar : $dasar;

        for ($i = 2, $username = $dasar; User::where('username', $username)->exists(); $i++) {
            $username = $dasar.$i;
        }

        return $username;
    }

    protected function dipakai(Model $baris): bool
    {
        return Kunjungan::where('nakes_id', $baris->getKey())->exists();
    }
}
