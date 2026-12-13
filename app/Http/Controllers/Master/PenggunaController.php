<?php

namespace App\Http\Controllers\Master;

use App\Enums\Peran;
use App\Http\Controllers\Controller;
use App\Http\Requests\PenggunaRequest;
use App\Models\AuditLog;
use App\Models\Puskesmas;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Akun yang dirujuk log audit tidak pernah dihapus, hanya dinonaktifkan. */
class PenggunaController extends Controller
{
    private const TAB = ['kasir' => 'Kasir', 'loket' => 'Loket / RM', 'admin' => 'Admin', 'kepala' => 'Kepala'];

    public function index(Request $request): View
    {
        $q = $request->string('q')->trim()->toString();
        $pola = '%'.addcslashes($q, '%_\\').'%';
        $arsip = $request->boolean('arsip');
        $tab = $request->string('tab')->toString();
        $urutan = ['nama' => 'nama', 'username' => 'username', 'email' => 'email', 'peran' => 'peran', 'login' => 'login_terakhir', '_status' => 'aktif'];
        $urut = $request->string('urut')->toString();
        $arah = $request->query('arah') === 'desc' ? 'desc' : 'asc';
        $ukuran = in_array($request->integer('ukuran'), [5, 10, 25, 50, 100], true) ? $request->integer('ukuran') : 10;
        $zona = $request->user()?->puskesmas->zona_waktu;

        $dasar = fn (): Builder => $this->milikSendiri()
            ->where('aktif', ! $arsip)
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('nama', 'like', $pola)
                ->orWhere('username', 'like', $pola)
                ->orWhere('email', 'like', $pola)));

        $daftar = $dasar()
            ->when(isset(self::TAB[$tab]), fn ($query) => $query->where('peran', $tab))
            ->orderBy($urutan[$urut] ?? 'nama', $arah)
            ->paginate($ukuran)->withQueryString();

        $baris = [];
        foreach ($daftar as $u) {
            $sel = fn (?string $teks, ?string $badge = null) => ['teks' => $teks ?? '—', 'badge' => $badge, 'num' => false];
            $baris[] = [
                'id' => (string) $u->getKey(),
                'arsip' => ! $u->aktif,
                'dipakai' => $this->punyaJejak($u),
                'tautan' => null,
                'vals' => ['nama' => $u->nama, 'username' => $u->username, 'email' => (string) $u->email, 'password' => '', 'peran' => $u->peran->value],
                'sel' => [
                    $sel($u->nama), $sel($u->username), $sel($u->email), $sel($u->peran->label()),
                    $sel($u->login_terakhir?->timezone($zona)->format('d-m-Y H:i')),
                    $u->aktif ? $sel('Aktif', 'b-g') : $sel('Nonaktif', 'b-n'),
                ],
            ];
        }

        $peran = collect(Peran::cases())->mapWithKeys(fn (Peran $p) => [$p->value => $p->label()])->all();

        return view('master.index', [
            'slug' => 'pengguna',
            'entitas' => 'Pengguna',
            'halaman' => 'Pengguna & Peran',
            'grid' => 'grid-cols-[44px_minmax(0,1.2fr)_130px_minmax(0,1.2fr)_170px_150px_100px_220px]',
            'arsipKata' => 'Nonaktif',
            'arsipAksi' => 'Nonaktifkan',
            'catatan' => 'Akun yang punya jejak audit tidak bisa dihapus, hanya dinonaktifkan. Peran menentukan menu dan hak akses.',
            'kolom' => [
                'nama' => ['label' => 'Nama Pengguna', 'full' => true, 'ph' => 'mis. Budi Santoso', 'rules' => ['required']],
                'username' => ['label' => 'Username', 'ph' => 'huruf kecil, tanpa spasi', 'rules' => ['required']],
                'email' => ['label' => 'Email (untuk masuk)', 'type' => 'email', 'ph' => 'nama@puskesmas.go.id', 'rules' => ['required']],
                'password' => ['label' => 'Password', 'type' => 'password', 'full' => true, 'ph' => 'kosongkan untuk dibuat otomatis / tidak diubah', 'rules' => []],
                'peran' => ['label' => 'Peran', 'type' => 'chips', 'full' => true, 'options' => $peran, 'def' => 'loket', 'rules' => ['required']],
            ],
            'tabel' => collect(['nama' => 'Nama', 'username' => 'Username', 'email' => 'Email', 'peran' => 'Peran', 'login' => 'Login Terakhir', '_status' => 'Status'])
                ->map(fn (string $label) => ['label' => $label])->all(),
            'baris' => $baris,
            'daftar' => $daftar,
            'tabs' => collect(['' => 'Semua'] + self::TAB)->map(fn (string $label, string $nilai) => [
                'label' => $label,
                'jumlah' => $dasar()->when($nilai !== '', fn ($query) => $query->where('peran', $nilai))->count(),
            ])->all(),
            'tab' => $tab,
            'q' => $q,
            'arsip' => $arsip,
            'urut' => $urut,
            'arah' => $arah,
            'ukuran' => $ukuran,
        ]);
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $user = $this->cari($id);

        return DB::transaction(fn (): RedirectResponse => $this->hapus($request, $user));
    }

    public function hapusBanyak(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['uuid']])['ids'];

        DB::transaction(function () use ($request, $ids) {
            foreach ($this->milikSendiri()->whereKey($ids)->get() as $user) {
                $this->hapus($request, $user);
            }
        });

        return back()->with('status', 'Selesai. Akun berjejak audit dinonaktifkan; akun sendiri dan Admin terakhir dilewati.');
    }

    public function store(PenggunaRequest $request): RedirectResponse
    {
        $password = $request->validated('password') ?: Str::password(12, symbols: false);

        DB::transaction(function () use ($request, $password) {
            $user = User::create([
                ...$request->safe()->except('password'),
                'puskesmas_id' => $request->user()?->puskesmas_id,
                'password' => $password,
            ]);
            AuditLog::catat('buat', 'Pengguna', $user->username);
        });

        return $this->denganPassword($request->validated('email'), $password);
    }

    public function update(PenggunaRequest $request, string $id): RedirectResponse
    {
        $user = $this->cari($id);

        return DB::transaction(function () use ($request, $user): RedirectResponse {
            if ($request->validated('peran') !== Peran::Admin->value && $this->adminTerakhir($user)) {
                return back()->withInput()->with('galat', 'Puskesmas harus punya sedikitnya satu Admin aktif.');
            }

            $user->update($request->safe()->except('password'));

            if ($request->validated('password')) {
                $user->update(['password' => $request->validated('password')]);
            }
            AuditLog::catat('ubah', 'Pengguna', $user->username);

            return redirect()->route('master.pengguna.index')->with('status', 'Perubahan berhasil disimpan');
        });
    }

    public function status(Request $request, string $id): RedirectResponse
    {
        $user = $this->cari($id);

        return DB::transaction(function () use ($request, $user): RedirectResponse {
            if ($user->aktif && $user->is($request->user())) {
                return back()->with('galat', 'Anda tidak bisa menonaktifkan akun sendiri.');
            }

            if ($user->aktif && $this->adminTerakhir($user)) {
                return back()->with('galat', 'Puskesmas harus punya sedikitnya satu Admin aktif.');
            }

            $user->update(['aktif' => ! $user->aktif]);
            AuditLog::catat($user->aktif ? 'pulihkan' : 'arsip', 'Pengguna', $user->username);

            return back()->with('status', $user->aktif ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.');
        });
    }

    public function resetPassword(string $id): RedirectResponse
    {
        $user = $this->cari($id);
        $password = Str::password(12, symbols: false);

        DB::transaction(function () use ($user, $password) {
            $user->forceFill(['password' => $password, 'gagal_login' => 0, 'terkunci_sampai' => null])->save();
            AuditLog::catat('ubah', 'Pengguna', $user->username, detail: ['aksi' => 'atur ulang password']);
        });

        return $this->denganPassword($user->email, $password);
    }

    /**
     * User tidak memakai global scope, jadi wajib difilter di sini.
     *
     * @return Builder<User>
     */
    private function milikSendiri(): Builder
    {
        return User::query()->where('puskesmas_id', auth()->user()?->puskesmas_id);
    }

    private function punyaJejak(User $user): bool
    {
        return DB::table('audit_log')->where('user_id', $user->getKey())->exists();
    }

    /** Hapus akun tanpa jejak audit; selain itu nonaktifkan. */
    private function hapus(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user()) || $this->adminTerakhir($user)) {
            return back()->with('galat', 'Akun sendiri dan Admin aktif terakhir tidak bisa dihapus.');
        }

        $jejak = $this->punyaJejak($user);
        $jejak ? $user->update(['aktif' => false]) : $user->delete();
        AuditLog::catat($jejak ? 'arsip' : 'hapus', 'Pengguna', $user->username);

        return back()->with('status', $jejak ? 'Akun punya jejak audit, jadi dinonaktifkan.' : '1 data berhasil dihapus');
    }

    private function cari(string $id): User
    {
        return $this->milikSendiri()->findOrFail($id);
    }

    private function adminTerakhir(User $user): bool
    {
        // Kunci baris puskesmas agar dua admin tidak saling menonaktifkan bersamaan.
        Puskesmas::whereKey($user->puskesmas_id)->lockForUpdate()->first();

        return $user->aktif && $user->peran === Peran::Admin
            && $this->milikSendiri()->where('peran', Peran::Admin)->where('aktif', true)->count() === 1;
    }

    private function denganPassword(string $email, string $password): RedirectResponse
    {
        return redirect()->route('master.pengguna.index')
            ->with('dialog', true)
            ->with('status', "Password sementara untuk {$email}: {$password} (hanya tampil sekali).");
    }
}
