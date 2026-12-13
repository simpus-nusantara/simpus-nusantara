<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterRequest;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CRUD bersama untuk data master: satu halaman daftar dengan form dalam modal.
 * Data yang sudah dipakai tidak dihapus, hanya diarsipkan.
 */
abstract class MasterController extends Controller
{
    public const SLUG = '';

    /** Nama entitas di judul modal dan log. */
    public const JUDUL = '';

    /** Judul di remah roti. */
    protected const HALAMAN = '';

    /** @var class-string<Model> */
    protected const KELAS = Model::class;

    /** Kolom yang unik di antara data aktif. */
    protected const UNIK = [];

    /** Kelas Tailwind harus tertulis utuh agar ikut dibangun. */
    protected const GRID = '';

    protected const ARSIP_KATA = 'Arsip';

    protected const ARSIP_AKSI = 'Arsipkan';

    protected const CATATAN = '';

    /** Label tombol referensi PCare; kosong bila master ini tidak punya referensi BPJS. */
    protected const REFERENSI = '';

    /** Tampilkan tombol Export Excel di daftar. */
    public const EKSPOR = false;

    /**
     * Isian form: nama => label, rules, dan opsional type (text|number|date|chips|select), options, ph, full, def.
     *
     * @return array<string, array<string, mixed>>
     */
    abstract public function kolom(): array;

    /**
     * Kolom tabel: nama => label, urut (ekspresi SQL), dan opsional teks (closure), badge (closure), num.
     *
     * @return array<string, array<string, mixed>>
     */
    abstract protected function tabel(): array;

    /**
     * Tab di atas tabel: [kolom, [nilai => label]].
     *
     * @return array{0: string, 1: array<string, string>}|null
     */
    protected function tab(): ?array
    {
        return null;
    }

    /** Apakah baris ini sudah dipakai data lain. */
    protected function dipakai(Model $baris): bool
    {
        return false;
    }

    /**
     * Tombol tambahan di kolom aksi: [label, url].
     *
     * @return array{0: string, 1: string}|null
     */
    protected function tautan(Model $baris): ?array
    {
        return null;
    }

    /** @return array<string, mixed> */
    public function aturan(?string $id): array
    {
        $aturan = array_map(fn (array $kolom) => $kolom['rules'], $this->kolom());

        foreach (static::UNIK as $nama) {
            $aturan[$nama][] = Rule::unique($this->namaTabel(), $nama)
                ->where('puskesmas_id', Context::get('puskesmas_id'))
                ->where('arsip', false)
                ->ignore($id);
        }

        return $aturan;
    }

    public function index(Request $request): View
    {
        $q = $request->string('q')->trim()->toString();
        $arsip = $request->boolean('arsip');
        $kolom = $this->kolom();
        $tabel = $this->tabel();
        $pola = '%'.addcslashes($q, '%_\\').'%';
        $teks = array_keys(array_filter($kolom, fn (array $k) => ($k['type'] ?? 'text') === 'text'));
        [$tabKolom, $tabPilihan] = $this->tab() ?? [null, []];
        $tab = $request->string('tab')->toString();
        $urut = $request->string('urut')->toString();
        $arah = $request->query('arah') === 'desc' ? 'desc' : 'asc';
        $ukuran = in_array($request->integer('ukuran'), [5, 10, 25, 50, 100], true) ? $request->integer('ukuran') : 10;

        $dasar = fn (): Builder => static::KELAS::query()
            ->where('arsip', $arsip)
            ->when($q !== '', fn ($query) => $query->where(function ($w) use ($teks, $pola) {
                foreach ($teks as $nama) {
                    $w->orWhere($nama, 'like', $pola);
                }
            }));

        $daftar = $dasar()
            ->when($tabKolom && isset($tabPilihan[$tab]), fn ($query) => $query->where($tabKolom, $tab))
            // Hanya ekspresi dari tabel() yang masuk ke SQL, bukan masukan pengguna.
            ->orderByRaw(($tabel[$urut]['urut'] ?? array_values($tabel)[0]['urut']).' '.$arah)
            ->paginate($ukuran, ['*'], 'page')
            ->withQueryString();

        $baris = [];
        foreach ($daftar as $model) {
            $baris[] = [
                'id' => (string) $model->getKey(),
                'arsip' => (bool) $model->getAttribute('arsip'),
                'dipakai' => $this->dipakai($model),
                'tautan' => $this->tautan($model),
                'vals' => collect(array_keys($kolom))->mapWithKeys(fn (string $n) => [$n => (string) $model->getAttribute($n)])->all(),
                'sel' => array_map(function (array $def, string $nama) use ($model, $kolom) {
                    $nilai = isset($def['teks']) ? $def['teks']($model) : $model->getAttribute($nama);
                    $nilai = $kolom[$nama]['options'][$nilai] ?? $nilai;

                    return [
                        'teks' => $nilai === null || $nilai === '' ? '—' : (string) $nilai,
                        'badge' => isset($def['badge']) ? $def['badge']((string) $nilai) : null,
                        'num' => $def['num'] ?? false,
                    ];
                }, $tabel, array_keys($tabel)),
            ];
        }

        return view('master.index', [
            'slug' => static::SLUG,
            'entitas' => static::JUDUL,
            'halaman' => static::HALAMAN ?: static::JUDUL,
            'grid' => static::GRID,
            'arsipKata' => static::ARSIP_KATA,
            'arsipAksi' => static::ARSIP_AKSI,
            'catatan' => static::CATATAN,
            'referensi' => static::REFERENSI,
            'ekspor' => static::EKSPOR,
            'kolom' => $kolom,
            'tabel' => $tabel,
            'baris' => $baris,
            'daftar' => $daftar,
            'tabs' => $tabKolom ? collect(['' => 'Semua'] + $tabPilihan)->map(fn (string $label, string $nilai) => [
                'label' => $label,
                'jumlah' => $dasar()->when($nilai !== '', fn ($query) => $query->where($tabKolom, $nilai))->count(),
            ])->all() : [],
            'tab' => $tab,
            'q' => $q,
            'arsip' => $arsip,
            'urut' => $urut,
            'arah' => $arah,
            'ukuran' => $ukuran,
        ]);
    }

    /** Unduh seluruh isian data (sesuai pencarian, tab, dan status arsip) sebagai Excel. */
    public function ekspor(Request $request): StreamedResponse
    {
        abort_unless(static::EKSPOR, 404);

        $q = $request->string('q')->trim()->toString();
        $arsip = $request->boolean('arsip');
        $pola = '%'.addcslashes($q, '%_\\').'%';
        $kolom = $this->kolom();
        $teks = array_keys(array_filter($kolom, fn (array $k) => ($k['type'] ?? 'text') === 'text'));
        [$tabKolom, $tabPilihan] = $this->tab() ?? [null, []];
        $tab = $request->string('tab')->toString();
        $tabel = $this->tabel();
        AuditLog::catat('ekspor', static::JUDUL, 'excel', detail: ['arsip' => $arsip, 'cari' => $q !== '']);

        return response()->streamDownload(function () use ($kolom, $arsip, $q, $teks, $pola, $tabKolom, $tabPilihan, $tab, $tabel) {
            $w = new Writer;
            $w->openToFile('php://output');
            $w->addRow(Row::fromValuesWithStyle([...array_column($kolom, 'label'), 'Status'], (new Style)->withFontBold(true)));

            static::KELAS::query()->where('arsip', $arsip)
                ->when($q !== '', fn ($query) => $query->where(function ($x) use ($teks, $pola) {
                    foreach ($teks as $nama) {
                        $x->orWhere($nama, 'like', $pola);
                    }
                }))
                ->when($tabKolom && isset($tabPilihan[$tab]), fn ($query) => $query->where($tabKolom, $tab))
                // Hanya ekspresi dari tabel() yang masuk ke SQL, bukan masukan pengguna.
                ->orderByRaw(array_values($tabel)[0]['urut'].' asc')
                ->lazy(500)
                ->each(function (Model $m) use ($w, $kolom, $arsip) {
                    $nilai = [];
                    foreach ($kolom as $nama => $def) {
                        $v = (string) $m->getAttribute($nama);
                        $nilai[] = (string) ($def['options'][$v] ?? $v);
                    }
                    $nilai[] = $arsip ? static::ARSIP_KATA : 'Aktif';
                    $w->addRow(new Row(array_map(fn (string $v) => Cell::fromValue($v), $nilai)));
                });

            $w->close();
        }, static::SLUG.'-'.now()->format('Ymd-His').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function store(MasterRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $baris = static::KELAS::create($request->validated());
            AuditLog::catat('buat', static::JUDUL, (string) $baris->getKey());
        });

        return $this->kembali('Data berhasil ditambahkan')->with('lagi', $request->boolean('lagi'));
    }

    public function update(MasterRequest $request, string $id): RedirectResponse
    {
        $baris = $this->cari($id);

        DB::transaction(function () use ($request, $baris) {
            $baris->update($request->validated());
            AuditLog::catat('ubah', static::JUDUL, (string) $baris->getKey());
        });

        return $this->kembali('Perubahan berhasil disimpan')->with('lagi', $request->boolean('lagi'));
    }

    public function arsip(string $id): RedirectResponse
    {
        $baris = $this->cari($id);
        $arsip = ! $baris->getAttribute('arsip');

        // Saat dipulihkan, nilainya bisa sudah dipakai data aktif lain.
        foreach ($arsip ? [] : static::UNIK as $nama) {
            $nilai = $baris->getAttribute($nama);

            if ($nilai !== null && static::KELAS::query()->where('arsip', false)->where($nama, $nilai)->exists()) {
                return back()->with('galat', "Tidak bisa dipulihkan: {$this->kolom()[$nama]['label']} sudah dipakai data aktif lain.");
            }
        }

        DB::transaction(function () use ($baris, $arsip) {
            $baris->update(['arsip' => $arsip]);
            AuditLog::catat($arsip ? 'arsip' : 'pulihkan', static::JUDUL, (string) $baris->getKey());
        });

        return $this->kembali($arsip ? 'Data diarsipkan' : 'Data diaktifkan kembali');
    }

    public function destroy(string $id): RedirectResponse
    {
        $baris = $this->cari($id);

        return $this->kembali(DB::transaction(fn (): bool => $this->hapus($baris))
            ? '1 data berhasil dihapus'
            : 'Data sudah dipakai, jadi diarsipkan, bukan dihapus.');
    }

    public function hapusBanyak(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['uuid']])['ids'];

        [$hapus, $arsip] = DB::transaction(function () use ($ids): array {
            $hasil = static::KELAS::query()->whereKey($ids)->get()->map(fn (Model $baris) => $this->hapus($baris));

            return [$hasil->filter()->count(), $hasil->reject()->count()];
        });

        return $this->kembali("{$hapus} data dihapus, {$arsip} diarsipkan karena sudah dipakai.");
    }

    /**
     * Pilihan relasi: data aktif milik puskesmas ini, ditambah yang sedang terpasang.
     *
     * @param  class-string<Model>  $model
     * @return array<string, mixed>
     */
    protected function relasi(string $label, string $model, string $nama): array
    {
        $id = request()->route('id');
        $terpasang = static::KELAS::query()->when($id, fn ($q) => $q->whereKey($id))->whereNotNull($nama)->pluck($nama);
        $options = [];

        foreach ($model::query()->where(fn ($w) => $w->where('arsip', false)->orWhereIn('id', $terpasang))->orderBy('nama')->get() as $item) {
            $options[(string) $item->getKey()] = $item->getAttribute('nama').($item->getAttribute('arsip') ? ' (arsip)' : '');
        }

        // Saat menyimpan, data arsip hanya sah bila memang sedang terpasang di baris ini.
        $sah = $id === null && ! request()->isMethod('GET')
            ? array_map(strval(...), $model::query()->where('arsip', false)->pluck('id')->all())
            : array_keys($options);

        return ['label' => $label, 'type' => 'select', 'full' => true, 'options' => $options, 'rules' => ['nullable', Rule::in($sah)]];
    }

    /**
     * @param  list<string>  $pilihan
     * @return array<string, mixed>
     */
    protected function pilihan(string $label, array $pilihan, bool $wajib = true, string $type = 'chips'): array
    {
        return [
            'label' => $label,
            'type' => $type,
            'full' => true,
            'options' => array_combine($pilihan, $pilihan),
            'def' => $type === 'chips' ? $pilihan[0] : '',
            'rules' => [$wajib ? 'required' : 'nullable', Rule::in($pilihan)],
        ];
    }

    /** @return array<string, mixed> */
    protected function statusKolom(): array
    {
        $arsip = request()->boolean('arsip');

        return ['label' => 'Status', 'urut' => 'arsip', 'teks' => fn () => $arsip ? static::ARSIP_KATA : 'Aktif', 'badge' => fn () => $arsip ? 'b-n' : 'b-g'];
    }

    /** @return bool benar bila terhapus, salah bila hanya diarsipkan */
    private function hapus(Model $baris): bool
    {
        $dipakai = $this->dipakai($baris);
        $dipakai ? $baris->update(['arsip' => true]) : $baris->delete();
        AuditLog::catat($dipakai ? 'arsip' : 'hapus', static::JUDUL, (string) $baris->getKey());

        return ! $dipakai;
    }

    private function cari(string $id): Model
    {
        return static::KELAS::query()->findOrFail($id);
    }

    private function namaTabel(): string
    {
        return (new (static::KELAS))->getTable();
    }

    /** Kembali ke daftar dengan saringan yang sedang dipakai. */
    private function kembali(string $pesan): RedirectResponse
    {
        $daftar = route('master.'.static::SLUG.'.index');
        $asal = url()->previous();

        $audit = route('audit');

        return redirect(str_starts_with($asal, $daftar) || str_starts_with($asal, $audit) ? $asal : $daftar)->with('status', $pesan);
    }
}
