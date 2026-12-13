<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Http\Controllers\Controller;
use App\Http\Requests\PasienRequest;
use App\Models\AuditLog;
use App\Models\NomorUrut;
use App\Models\Pasien;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Ekspor dan impor data pasien dalam format Excel (.xlsx). */
class PasienExcelController extends Controller
{
    private const MAKS_BARIS = 2000;

    /** Judul kolom (urutan file) => kolom tabel. "No. RM" hanya ada pada ekspor. */
    private const KOLOM = [
        'NIK' => 'nik', 'No. KK' => 'no_kk', 'Hubungan Keluarga' => 'hubungan_keluarga', 'No. BPJS' => 'no_bpjs', 'Nama' => 'nama',
        'Jenis Kelamin (L/P)' => 'jk', 'Tempat Lahir' => 'tempat_lahir', 'Tanggal Lahir (YYYY-MM-DD)' => 'tgl_lahir', 'Golongan Darah' => 'gol_darah',
        'Alamat' => 'alamat', 'RT' => 'rt', 'RW' => 'rw', 'Kode Wilayah Desa' => 'wilayah_kode', 'Telepon' => 'telepon', 'Alergi' => 'alergi',
    ];

    public function ekspor(Request $request): StreamedResponse
    {
        $q = $request->string('q')->trim()->toString();
        $arsip = $request->boolean('arsip');
        AuditLog::catat('ekspor', 'Pasien', 'excel', detail: ['arsip' => $arsip, 'cari' => $q !== '']);

        return $this->unduh('pasien-'.now()->format('Ymd-His').'.xlsx', function (Writer $w) use ($q, $arsip) {
            $w->addRow(Row::fromValuesWithStyle(['No. RM', ...array_keys(self::KOLOM)], $this->gayaJudul()));

            Pasien::query()->where('arsip', $arsip)->when($q !== '', fn ($query) => $query->cari($q))
                ->orderBy('no_rm')->lazyById(500)
                ->each(fn (Pasien $p) => $w->addRow($this->baris([$p->no_rm, ...array_map(
                    fn (string $k) => $k === 'tgl_lahir' ? $p->tgl_lahir->toDateString() : (string) $p->getAttribute($k),
                    array_values(self::KOLOM),
                )])));
        });
    }

    public function templat(): StreamedResponse
    {
        return $this->unduh('templat-impor-pasien.xlsx', function (Writer $w) {
            $w->addRow(Row::fromValuesWithStyle(array_keys(self::KOLOM), $this->gayaJudul()));
            $w->addRow($this->baris(['3201010101900001', '', 'Kepala Keluarga', '', 'Siti Aminah', 'P', 'Bogor', '1990-05-17', 'O', 'Jl. Melati No. 1', '003', '005', '1101012001', '08123456789', '']));
        });
    }

    public function impor(Request $request): RedirectResponse
    {
        $request->validate(['berkas' => ['required', 'file', 'mimes:xlsx', 'max:5120']], [
            'berkas.required' => 'Pilih berkas Excel (.xlsx) terlebih dahulu.',
            'berkas.mimes' => 'Berkas harus berformat .xlsx.',
            'berkas.max' => 'Ukuran berkas maksimal 5 MB.',
        ]);

        try {
            $baris = $this->bacaBaris($request->file('berkas')->getRealPath());
        } catch (Throwable) {
            return back()->with('galat', 'Berkas tidak dapat dibaca. Gunakan templat impor.');
        }

        if ($baris === null) {
            return back()->with('galat', 'Judul kolom tidak sesuai. Unduh templat impor dan isi sesuai kolomnya.');
        }

        if (count($baris) > self::MAKS_BARIS) {
            return back()->with('galat', 'Maksimal '.self::MAKS_BARIS.' baris per impor.');
        }

        [$masuk, $galat] = $this->simpan($baris);
        AuditLog::catat('impor', 'Pasien', 'excel', detail: ['masuk' => $masuk, 'ditolak' => count($galat)]);

        $ringkas = array_slice($galat, 0, 15);
        $sisa = count($galat) - count($ringkas);
        $pesan = "{$masuk} pasien diimpor".($galat ? ', '.count($galat).' baris dilewati' : '').'.';

        return back()->with($masuk > 0 ? 'status' : 'galat', $pesan)
            ->with('galat_impor', $sisa > 0 ? [...$ringkas, "…dan {$sisa} baris lainnya."] : $ringkas);
    }

    /**
     * @param  list<array{int, array<string, string>}>  $baris  [nomor baris di Excel, isian]
     * @return array{int, list<string>} jumlah masuk dan daftar galat
     */
    private function simpan(array $baris): array
    {
        $galat = [];
        $masuk = 0;
        $nikAda = Pasien::query()->where('arsip', false)->whereNotNull('nik')->pluck('nik')->flip()->all();

        DB::transaction(function () use ($baris, &$galat, &$masuk, &$nikAda) {
            foreach ($baris as [$nomor, $isi]) {
                $v = Validator::make($isi, PasienRequest::aturan(), (new PasienRequest)->messages(), (new PasienRequest)->attributes());

                if ($v->fails()) {
                    $galat[] = "Baris {$nomor}: ".$v->errors()->first();

                    continue;
                }

                $nik = $isi['nik'];

                if ($nik !== PasienRequest::TANPA_IDENTITAS && isset($nikAda[$nik])) {
                    $galat[] = "Baris {$nomor}: NIK sudah terdaftar.";

                    continue;
                }

                Pasien::create([...$v->validated(), 'alergi' => $isi['alergi'] ?: null, 'jaminan' => $isi['no_bpjs'] !== '' ? 'BPJS' : 'Umum', 'no_rm' => sprintf('RM-%06d', NomorUrut::ambil('rm'))]);
                $nikAda[$nik] = true;
                $masuk++;
            }
        }, 3);

        return [$masuk, $galat];
    }

    /**
     * Baca lembar pertama. Null bila judul kolom tidak cocok dengan templat.
     *
     * @return list<array{int, array<string, string>}>|null
     */
    private function bacaBaris(string $path): ?array
    {
        $reader = new Reader;
        $reader->open($path);
        $hasil = [];
        $peta = null;

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $i => $row) {
                $nilai = array_map($this->teks(...), $row->toArray());

                if ($peta === null) {
                    $peta = array_flip(array_map(trim(...), $nilai));
                    if (array_diff(array_keys(self::KOLOM), array_keys($peta))) {
                        $reader->close();

                        return null;
                    }

                    continue;
                }

                if (implode('', $nilai) === '') {
                    continue;
                }

                $isi = [];
                foreach (self::KOLOM as $judul => $kolom) {
                    $isi[$kolom] = $nilai[$peta[$judul]] ?? '';
                }
                $isi['jk'] = strtoupper($isi['jk']);
                $isi['gol_darah'] = strtoupper($isi['gol_darah']);
                $hasil[] = [$i, $isi];
            }

            break;
        }

        $reader->close();

        return $hasil;
    }

    private function teks(mixed $nilai): string
    {
        return match (true) {
            $nilai instanceof \DateTimeInterface => $nilai->format('Y-m-d'),
            is_float($nilai) && floor($nilai) === $nilai => (string) (int) $nilai,
            default => trim((string) $nilai),
        };
    }

    /**
     * Semua sel berupa teks (NIK/No. BPJS tidak boleh kehilangan angka nol). OpenSpout menulis
     * teks sebagai teks, bukan rumus, jadi isi yang diawali "=" aman dibuka di Excel.
     *
     * @param  list<string>  $nilai
     */
    private function baris(array $nilai): Row
    {
        return new Row(array_map(fn (string $v) => Cell::fromValue($v), $nilai));
    }

    private function gayaJudul(): Style
    {
        return (new Style)->withFontBold(true);
    }

    /** @param  callable(Writer): void  $isi */
    private function unduh(string $nama, callable $isi): StreamedResponse
    {
        return response()->streamDownload(function () use ($isi) {
            $w = new Writer;
            $w->openToFile('php://output');
            $isi($w);
            $w->close();
        }, $nama, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
