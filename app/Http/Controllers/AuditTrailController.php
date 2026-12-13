<?php

namespace App\Http\Controllers;

use App\Models\Gudang;
use App\Models\Nakes;
use App\Models\Obat;
use App\Models\Pasien;
use App\Models\Poli;
use App\Models\Tarif;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Semua data yang sudah "dihapus" (diarsipkan atau dinonaktifkan), per jenis, lengkap dengan tombol pulihkan. */
class AuditTrailController extends Controller
{
    /**
     * Jenis => [label, model, kolom nama, kolom kode, rute pulihkan, kolom pencarian].
     *
     * @var array<string, array{0: string, 1: class-string<Model>, 2: string, 3: string, 4: string, 5: list<string>}>
     */
    private const JENIS = [
        'pasien' => ['Pasien', Pasien::class, 'nama', 'no_rm', 'pasien.arsip', ['nama', 'no_rm', 'nik', 'no_bpjs']],
        'poli' => ['Poli', Poli::class, 'nama', 'bpjs', 'master.poli.arsip', ['nama', 'bpjs']],
        'nakes' => ['Nakes', Nakes::class, 'nama', 'nik', 'master.nakes.arsip', ['nama', 'nik', 'str', 'kode_bpjs']],
        'tarif' => ['Tindakan', Tarif::class, 'nama', 'kode', 'master.tarif.arsip', ['nama', 'kode']],
        'obat' => ['Obat', Obat::class, 'nama', 'kode', 'master.obat.arsip', ['nama', 'kode']],
        'gudang' => ['Gudang', Gudang::class, 'nama', 'kode', 'master.gudang.arsip', ['nama', 'kode']],
        'pengguna' => ['Pengguna', User::class, 'nama', 'username', 'master.pengguna.status', ['nama', 'username', 'email']],
    ];

    public function __invoke(Request $request): View
    {
        $jenis = array_key_exists($request->string('jenis')->toString(), self::JENIS) ? $request->string('jenis')->toString() : 'pasien';
        $q = $request->string('q')->trim()->toString();
        $ukuran = in_array($request->integer('ukuran'), [5, 10, 25, 50, 100], true) ? $request->integer('ukuran') : 10;
        $zona = $request->user()?->puskesmas->zona_waktu ?? 'Asia/Jakarta';

        $jumlah = [];
        foreach (self::JENIS as $kunci => [, $kelas]) {
            $jumlah[$kunci] = $this->terhapus($kelas, $request)->count();
        }

        [$label, $kelas, $nama, $kode, $rute, $cari] = self::JENIS[$jenis];
        $pola = '%'.addcslashes($q, '%_\\').'%';
        $daftar = $this->terhapus($kelas, $request)
            ->when($q !== '', fn (Builder $w) => $w->where(fn (Builder $c) => array_map(fn (string $k) => $c->orWhere($k, 'like', $pola), $cari)))
            ->latest('updated_at')
            ->paginate($ukuran)->withQueryString();

        return view('audit.index', [
            'jenis' => $jenis,
            'tabs' => array_map(fn (array $j, string $k) => ['label' => $j[0], 'jumlah' => $jumlah[$k]], self::JENIS, array_keys(self::JENIS)),
            'kunci' => array_keys(self::JENIS),
            'label' => $label,
            'daftar' => $daftar,
            'nama' => $nama,
            'kode' => $kode,
            'rute' => $rute,
            'q' => $q,
            'ukuran' => $ukuran,
            'zona' => $zona,
        ]);
    }

    /**
     * @param  class-string<Model>  $kelas
     * @return Builder<Model>
     */
    private function terhapus(string $kelas, Request $request): Builder
    {
        // Pengguna tidak memakai kolom arsip dan tidak dibatasi otomatis per puskesmas.
        return $kelas === User::class
            ? User::query()->where('puskesmas_id', $request->user()?->puskesmas_id)->where('aktif', false)
            : $kelas::query()->where('arsip', true);
    }
}
