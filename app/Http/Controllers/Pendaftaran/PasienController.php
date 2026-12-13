<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Http\Controllers\Controller;
use App\Http\Requests\PasienRequest;
use App\Models\AuditLog;
use App\Models\NomorUrut;
use App\Models\Pasien;
use App\Models\Wilayah;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Data pasien tidak pernah dihapus, hanya diarsipkan. */
class PasienController extends Controller
{
    private const URUT = ['no_rm' => 'no_rm', 'nama' => 'nama', 'nik' => 'nik', 'no_bpjs' => 'no_bpjs', 'umur' => 'tgl_lahir'];

    public function index(Request $request): View
    {
        $q = $request->string('q')->trim()->toString();
        $arsip = $request->boolean('arsip');
        $urut = $request->string('urut')->toString();
        $arah = $request->query('arah') === 'desc' ? 'desc' : 'asc';
        $ukuran = in_array($request->integer('ukuran'), [5, 10, 25, 50, 100], true) ? $request->integer('ukuran') : 10;

        $daftar = Pasien::query()
            ->where('arsip', $arsip)
            ->when($q !== '', fn ($query) => $query->cari($q))
            ->when(isset(self::URUT[$urut]), fn ($w) => $w->orderBy(self::URUT[$urut], $arah), fn ($w) => $w->latest()->orderByDesc('no_rm'))
            ->paginate($ukuran)->withQueryString();

        return view('pendaftaran.pasien', [
            'q' => $q,
            'arsip' => $arsip,
            'urut' => $urut,
            'arah' => $arah,
            'ukuran' => $ukuran,
            'daftar' => $daftar,
            'desa' => DB::table('wilayah')->whereIn('kode', $daftar->pluck('wilayah_kode')->filter())->pluck('nama', 'kode'),
        ]);
    }

    public function create(): View
    {
        return $this->form(null);
    }

    public function edit(string $id): View
    {
        return $this->form(Pasien::findOrFail($id));
    }

    public function store(PasienRequest $request): RedirectResponse
    {
        $pasien = DB::transaction(function () use ($request): Pasien {
            $pasien = Pasien::create([
                ...$request->validated(),
                'jaminan' => $request->filled('no_bpjs') ? 'BPJS' : 'Umum',
                'no_rm' => sprintf('RM-%06d', NomorUrut::ambil('rm')),
            ]);
            AuditLog::catat('buat', 'Pasien', $pasien->no_rm);

            return $pasien;
        }, 3);

        return redirect()->route($request->boolean('daftarkan') ? 'kunjungan.daftar' : 'pasien.show', $request->boolean('daftarkan') ? ['pasien' => $pasien->getKey()] : $pasien->getKey())
            ->with('status', "Pasien terdaftar dengan No. RM {$pasien->no_rm}.");
    }

    public function show(string $id): View
    {
        $pasien = Pasien::findOrFail($id);
        AuditLog::catat('lihat', 'Pasien', $pasien->no_rm);

        $riwayat = $pasien->kunjungan()->with('poli', 'nakes')->orderByDesc('tanggal')->latest()->limit(50)->get();

        return view('pendaftaran.detail', [
            'pasien' => $pasien,
            'wilayah' => DB::table('wilayah')->whereIn('kode', Wilayah::rantai($pasien->wilayah_kode))->orderBy('level')->pluck('nama')->all(),
            'riwayat' => $riwayat,
            'jumlah' => $pasien->kunjungan()->count(),
            'keluarga' => $pasien->no_kk && $pasien->no_kk !== PasienRequest::TANPA_IDENTITAS
                ? Pasien::where('arsip', false)->where('no_kk', $pasien->no_kk)->whereKeyNot($pasien->getKey())->orderBy('tgl_lahir')->get()
                : collect(),
        ]);
    }

    public function alergi(Request $request, string $id): RedirectResponse
    {
        $pasien = Pasien::findOrFail($id);
        $data = $request->validate(['alergi' => ['nullable', 'string', 'max:255']]);

        DB::transaction(function () use ($pasien, $data) {
            $pasien->update($data);
            AuditLog::catat('ubah', 'Pasien', $pasien->no_rm, detail: ['alergi' => true]);
        });

        return back()->with('status', 'Catatan alergi disimpan.');
    }

    public function update(PasienRequest $request, string $id): RedirectResponse
    {
        $pasien = Pasien::findOrFail($id);

        DB::transaction(function () use ($request, $pasien) {
            $pasien->update([...$request->validated(), 'jaminan' => $request->filled('no_bpjs') ? 'BPJS' : 'Umum']);
            AuditLog::catat('ubah', 'Pasien', $pasien->no_rm);
        });

        return redirect()->route('pasien.show', $pasien->id)->with('status', 'Perubahan tersimpan.');
    }

    public function arsip(string $id): RedirectResponse
    {
        $pasien = Pasien::findOrFail($id);
        $nik = $pasien->nik;

        if ($pasien->arsip && $nik && $nik !== PasienRequest::TANPA_IDENTITAS && Pasien::where('arsip', false)->where('nik', $nik)->exists()) {
            return back()->with('galat', 'Tidak bisa dipulihkan: NIK sudah dipakai pasien aktif lain.');
        }

        DB::transaction(function () use ($pasien) {
            $pasien->update(['arsip' => ! $pasien->arsip]);
            AuditLog::catat($pasien->arsip ? 'arsip' : 'pulihkan', 'Pasien', $pasien->no_rm);
        });

        return back()->with('status', $pasien->arsip ? 'Pasien diarsipkan.' : 'Pasien dipulihkan.');
    }

    private function form(?Pasien $pasien): View
    {
        return view('pendaftaran.form', [
            'pasien' => $pasien,
            'rantai' => Wilayah::rantai(old('wilayah_kode', $pasien?->wilayah_kode)),
        ]);
    }
}
