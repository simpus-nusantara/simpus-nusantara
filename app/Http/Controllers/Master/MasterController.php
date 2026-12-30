<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterRequest;
use App\Models\AuditLog;
use App\Models\Integrasi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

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

    /** Tampilkan tombol Impor Excel (dan templat) di daftar. */
    public const IMPOR = false;

    private const MAKS_BARIS_IMPOR = 2000;

    /**
     * Isian form: nama => label, rules, dan opsional type (text|number|date|chips|select|password), options, ph, full, def, autocomplete, lihat.
     * Isian password tidak pernah dikirim balik ke peramban maupun diekspor; dikosongkan berarti tidak diubah.
     * `lihat` = rute untuk menampilkan password tersimpan atas permintaan (tombol mata).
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
     * Tombol tambahan di kolom aksi: [label, url, ikon (opsional)].
     *
     * @return array{0: string, 1: string, 2?: string}|null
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
                'vals' => collect(array_keys($kolom))->mapWithKeys(fn (string $n) => [$n => match (true) {
                    ($kolom[$n]['type'] ?? '') !== 'password' => (string) $model->getAttribute($n),
                    // Password tersimpan hanya ditandai; nilai aslinya tidak ikut ke halaman.
                    isset($kolom[$n]['lihat']) && $model->getRawOriginal($n) !== null => Integrasi::MASK,
                    default => '',
                }])->all(),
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
            'impor' => static::IMPOR,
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
        $kolom = array_filter($this->kolom(), fn (array $k) => ($k['type'] ?? '') !== 'password');
        $teks = array_keys(array_filter($kolom, fn (array $k) => ($k['type'] ?? 'text') === 'text'));
        [$tabKolom, $tabPilihan] = $this->tab() ?? [null, []];
        $tab = $request->string('tab')->toString();
        $tabel = $this->tabel();
        AuditLog::catat('ekspor', static::JUDUL, 'excel', detail: ['arsip' => $arsip, 'cari' => $q !== '']);

        return response()->streamDownload(function () use ($kolom, $arsip, $q, $teks, $pola, $tabKolom, $tabPilihan, $tab, $tabel) {
            $w = new Writer;
            $w->openToFile('php://output');
            $w->addRow(Row::fromValues([...array_column($kolom, 'label'), 'Status'], (new Style)->setFontBold()));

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
                    $w->addRow(new Row(array_map(fn (string $v) => new StringCell($v, null), $nilai)));
                });

            $w->close();
        }, static::SLUG.'-'.now()->format('Ymd-His').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Baris contoh pada templat impor: nama kolom => isian.
     *
     * @return array<string, string>
     */
    protected function contohImpor(): array
    {
        return [];
    }

    /** Templat impor: judul kolom sama dengan form, ditambah satu baris contoh. */
    public function templat(): StreamedResponse
    {
        abort_unless(static::IMPOR, 404);
        $kolom = $this->kolom();

        return response()->streamDownload(function () use ($kolom) {
            $w = new Writer;
            $w->openToFile('php://output');
            $w->addRow(Row::fromValues(array_column($kolom, 'label'), (new Style)->setFontBold()));
            $contoh = $this->contohImpor();
            $contoh && $w->addRow(new Row(array_map(fn (string $nama) => new StringCell($contoh[$nama] ?? '', null), array_keys($kolom))));
            $w->close();
        }, 'templat-impor-'.static::SLUG.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Impor dari Excel: baris tidak valid dilewati, sisanya disimpan. Berkas hasil ekspor juga bisa dipakai. */
    public function impor(Request $request): RedirectResponse
    {
        abort_unless(static::IMPOR, 404);
        $request->validate(['berkas' => ['required', 'file', 'mimes:xlsx', 'max:5120']], [
            'berkas.required' => 'Pilih berkas Excel (.xlsx) terlebih dahulu.',
            'berkas.mimes' => 'Berkas harus berformat .xlsx.',
            'berkas.max' => 'Ukuran berkas maksimal 5 MB.',
        ]);

        $kolom = $this->kolom();

        try {
            $baris = $this->bacaImpor($request->file('berkas')->getRealPath(), $kolom);
        } catch (Throwable) {
            return back()->with('galat', 'Berkas tidak dapat dibaca. Gunakan templat impor.');
        }

        if ($baris === null) {
            return back()->with('galat', 'Judul kolom tidak sesuai. Unduh templat impor dan isi sesuai kolomnya.');
        }

        if (count($baris) > self::MAKS_BARIS_IMPOR) {
            return back()->with('galat', 'Maksimal '.self::MAKS_BARIS_IMPOR.' baris per impor.');
        }

        $pesan = (new MasterRequest)->messages();
        $atribut = array_map(fn (array $k) => $k['label'], $kolom);
        $galat = [];
        $masuk = 0;

        DB::transaction(function () use ($baris, $pesan, $atribut, &$galat, &$masuk) {
            foreach ($baris as [$nomor, $isi]) {
                $v = Validator::make($isi, $this->aturan(null), $pesan, $atribut);

                if ($v->fails()) {
                    $galat[] = "Baris {$nomor}: ".$v->errors()->first();

                    continue;
                }

                static::KELAS::create($v->validated());
                $masuk++;
            }
        });

        AuditLog::catat('impor', static::JUDUL, 'excel', detail: ['masuk' => $masuk, 'ditolak' => count($galat)]);
        $ringkas = array_slice($galat, 0, 15);
        $sisa = count($galat) - count($ringkas);
        $teks = "{$masuk} data diimpor".($galat ? ', '.count($galat).' baris dilewati' : '').'.';

        return back()->with($masuk > 0 ? 'status' : 'galat', $teks)
            ->with('galat_impor', $sisa > 0 ? [...$ringkas, "…dan {$sisa} baris lainnya."] : $ringkas);
    }

    /**
     * Baca lembar pertama. Null bila ada kolom wajib yang judulnya tidak ditemukan.
     *
     * @param  array<string, array<string, mixed>>  $kolom
     * @return list<array{int, array<string, string>}>|null
     */
    private function bacaImpor(string $path, array $kolom): ?array
    {
        $norm = fn (mixed $v): string => mb_strtolower(trim((string) $v));
        $label = [];
        foreach ($kolom as $nama => $def) {
            $label[$norm($def['label'])] = $nama;
        }

        $reader = new Reader;
        $reader->open($path);
        $hasil = [];
        $peta = null;

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $i => $row) {
                $sel = $row->toArray();

                if ($peta === null) {
                    $peta = [];
                    foreach ($sel as $idx => $judul) {
                        isset($label[$norm($judul)]) && $peta[$idx] = $label[$norm($judul)];
                    }
                    $hilang = array_filter(array_keys($kolom), fn (string $n) => ! in_array($n, $peta, true) && in_array('required', $kolom[$n]['rules'], true));

                    if ($hilang) {
                        $peta = null;
                        break;
                    }

                    continue;
                }

                $isi = array_fill_keys(array_keys($kolom), '');
                foreach ($peta as $idx => $nama) {
                    $v = $sel[$idx] ?? '';
                    $v = is_float($v) && floor($v) === $v ? (string) (int) $v : trim((string) ($v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v));
                    // Pilihan boleh ditulis sebagai nilai atau label, tanpa membedakan huruf besar-kecil.
                    foreach ($kolom[$nama]['options'] ?? [] as $kunci => $teks) {
                        if ($norm($v) === $norm($kunci) || $norm($v) === $norm($teks)) {
                            $v = (string) $kunci;
                        }
                    }
                    $isi[$nama] = $v;
                }

                if (implode('', $isi) !== '') {
                    $hasil[] = [$i, $isi];
                }
            }

            break;
        }

        $reader->close();

        return $peta === null ? null : $hasil;
    }

    public function store(MasterRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $baris = static::KELAS::create($this->isian($request));
            $this->sesudahSimpan($baris, $request);
            AuditLog::catat('buat', static::JUDUL, (string) $baris->getKey());
        });

        return $this->kembali('Data berhasil ditambahkan')->with('lagi', $request->boolean('lagi'));
    }

    public function update(MasterRequest $request, string $id): RedirectResponse
    {
        $baris = $this->cari($id);

        DB::transaction(function () use ($request, $baris) {
            $baris->update($this->isian($request));
            $this->sesudahSimpan($baris, $request);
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

    /** Untuk data di luar tabel master ini; berjalan dalam transaksi yang sama. */
    protected function sesudahSimpan(Model $baris, MasterRequest $request): void {}

    /**
     * Isian simpan: password yang dikosongkan atau masih bertanda tidak menimpa yang tersimpan.
     *
     * @return array<string, mixed>
     */
    protected function isian(MasterRequest $request): array
    {
        $rahasia = array_keys(array_filter($this->kolom(), fn (array $k) => ($k['type'] ?? '') === 'password'));

        return array_filter($request->validated(), fn (mixed $v, string $n) => ! in_array($n, $rahasia, true) || ! in_array((string) $v, ['', Integrasi::MASK], true), ARRAY_FILTER_USE_BOTH);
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
