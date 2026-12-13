<?php

namespace App\Http\Controllers\Lab;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LabKatalog;
use App\Models\LabTindakan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Master tindakan lab: puskesmas memilih dari katalog bersama, atau menambah tindakan sendiri. */
class LabTindakanController extends Controller
{
    private const JUDUL = 'Tindakan Lab';

    public function index(Request $request): View
    {
        $tab = $request->query('tab') === 'katalog' ? 'katalog' : 'digunakan';
        $q = $request->string('q')->trim()->toString();
        $kelompok = $request->string('kelompok')->toString();
        $arsip = $request->boolean('arsip');
        $ukuran = in_array($request->integer('ukuran'), [10, 25, 50, 100], true) ? $request->integer('ukuran') : 25;
        $pola = '%'.addcslashes($q, '%_\\').'%';

        $cari = fn ($w) => $w->when($q !== '', fn ($x) => $x->where(fn ($c) => $c->where('nama', 'like', $pola)->orWhere('kode', 'like', $pola)))
            ->when($kelompok !== '', fn ($x) => $x->where('kelompok', $kelompok));

        $dipakai = LabTindakan::query()->where('arsip', false)->whereNotNull('katalog_kode')->pluck('katalog_kode')->all();

        $daftar = $tab === 'katalog'
            ? LabKatalog::query()->tap($cari)->with('parameter')->orderBy('kelompok')->orderBy('kode')->paginate($ukuran)->withQueryString()
            : LabTindakan::query()->tap($cari)->where('arsip', $arsip)->orderBy('kelompok')->orderBy('nama')->paginate($ukuran)->withQueryString();

        return view('lab.master', [
            'tab' => $tab,
            'daftar' => $daftar,
            'q' => $q,
            'kelompok' => $kelompok,
            'arsip' => $arsip,
            'ukuran' => $ukuran,
            'dipakai' => $dipakai,
            'kelompokList' => LabKatalog::query()->distinct()->orderBy('kelompok')->pluck('kelompok')->all(),
            'jumlah' => [
                'digunakan' => LabTindakan::where('arsip', false)->count(),
                'katalog' => LabKatalog::count(),
            ],
        ]);
    }

    /** Gunakan tindakan terpilih dari katalog (atau seluruh kelompok). Yang sudah dipakai dilewati. */
    public function gunakan(Request $request): RedirectResponse
    {
        $isi = $request->validate([
            'kode' => ['nullable', 'array', 'max:200'],
            'kode.*' => ['string', 'exists:lab_katalog,kode'],
            'kelompok' => ['nullable', 'string', 'exists:lab_katalog,kelompok'],
        ]);

        $kode = collect($isi['kode'] ?? [])
            ->when(! empty($isi['kelompok']), fn ($c) => $c->merge(LabKatalog::where('kelompok', $isi['kelompok'])->pluck('kode')))
            ->unique()->values();

        if ($kode->isEmpty()) {
            throw ValidationException::withMessages(['kode' => 'Pilih minimal satu tindakan dari katalog.']);
        }

        [$baru, $dipulihkan, $dilewati] = DB::transaction(function () use ($kode): array {
            [$baru, $dipulihkan, $dilewati] = [0, 0, 0];
            $aktif = LabTindakan::where('arsip', false)->pluck('katalog_kode', 'kode');

            foreach (LabKatalog::whereIn('kode', $kode)->orderBy('kode')->get() as $k) {
                if ($aktif->contains($k->kode)) {
                    $dilewati++;

                    continue;
                }

                // Kode sudah dipakai tindakan manual yang aktif: lewati agar tidak bentrok.
                if ($aktif->has($k->kode)) {
                    $dilewati++;

                    continue;
                }

                $lama = LabTindakan::where('katalog_kode', $k->kode)->where('arsip', true)->first();

                if ($lama) {
                    $lama->update(['arsip' => false]);
                    AuditLog::catat('pulihkan', self::JUDUL, (string) $lama->getKey());
                    $dipulihkan++;

                    continue;
                }

                $t = LabTindakan::create(['katalog_kode' => $k->kode, 'kode' => $k->kode, 'nama' => $k->nama, 'kelompok' => $k->kelompok, 'spesimen' => $k->spesimen, 'tarif' => 0]);
                AuditLog::catat('buat', self::JUDUL, (string) $t->getKey(), detail: ['katalog' => $k->kode]);
                $baru++;
            }

            return [$baru, $dipulihkan, $dilewati];
        });

        $pesan = "{$baru} tindakan ditambahkan".($dipulihkan ? ", {$dipulihkan} dipulihkan dari arsip" : '').($dilewati ? ", {$dilewati} sudah digunakan" : '').'.';

        return redirect()->route('lab.master', ['tab' => 'digunakan'])->with('status', $pesan);
    }

    /** Tindakan manual: untuk pemeriksaan yang belum ada di katalog. */
    public function store(Request $request): RedirectResponse
    {
        $isi = $request->validate([
            'kode' => ['required', 'string', 'max:20', Rule::unique('lab_tindakan', 'kode_aktif')->where('puskesmas_id', Context::get('puskesmas_id'))],
            ...$this->aturan(),
        ], $this->pesan());

        $t = DB::transaction(function () use ($isi): LabTindakan {
            $t = LabTindakan::create([...$isi, 'katalog_kode' => null]);
            AuditLog::catat('buat', self::JUDUL, (string) $t->getKey(), detail: ['manual' => true]);

            return $t;
        });

        return redirect()->route('lab.master', ['tab' => 'digunakan'])->with('status', "Tindakan {$t->nama} ditambahkan.");
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $t = LabTindakan::findOrFail($id);
        $isi = $request->validate([
            // Kode tindakan dari katalog tidak diubah agar tetap cocok dengan katalog.
            'kode' => [$t->katalog_kode ? 'prohibited' : 'required', 'string', 'max:20', Rule::unique('lab_tindakan', 'kode_aktif')->where('puskesmas_id', Context::get('puskesmas_id'))->ignore($t->getKey())],
            ...$this->aturan(),
        ], $this->pesan());

        DB::transaction(function () use ($t, $isi) {
            $t->update($isi);
            AuditLog::catat('ubah', self::JUDUL, (string) $t->getKey());
        });

        return redirect()->back()->with('status', "Tindakan {$t->nama} diperbarui.");
    }

    /** Arsipkan atau pulihkan; data yang pernah dipakai tidak dihapus. */
    public function arsip(string $id): RedirectResponse
    {
        $t = LabTindakan::findOrFail($id);

        if ($t->arsip && LabTindakan::where('arsip', false)->where('kode', $t->kode)->exists()) {
            return back()->with('galat', "Kode {$t->kode} sudah dipakai tindakan aktif lain, tidak bisa dipulihkan.");
        }

        DB::transaction(function () use ($t) {
            $t->update(['arsip' => ! $t->arsip]);
            AuditLog::catat($t->arsip ? 'arsip' : 'pulihkan', self::JUDUL, (string) $t->getKey());
        });

        return back()->with('status', $t->arsip ? "Tindakan {$t->nama} diarsipkan." : "Tindakan {$t->nama} dipulihkan.");
    }

    /** @return array<string, array<int, mixed>> */
    private function aturan(): array
    {
        return [
            'nama' => ['required', 'string', 'max:120'],
            'kelompok' => ['required', 'string', 'max:40'],
            'spesimen' => ['nullable', 'string', 'max:40'],
            'tarif' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ];
    }

    /** @return array<string, string> */
    private function pesan(): array
    {
        return ['kode.unique' => 'Kode sudah dipakai tindakan lab lain yang aktif.', 'kode.prohibited' => 'Kode tindakan dari katalog tidak dapat diubah.'];
    }
}
