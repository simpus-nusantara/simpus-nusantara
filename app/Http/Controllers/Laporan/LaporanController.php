<?php

namespace App\Http\Controllers\Laporan;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LaporanDataDasar;
use App\Models\LaporanManual;
use App\Support\FormulirManual;
use App\Support\FormulirDataDasar;
use App\Support\LaporanBulanan;
use App\Support\LaporanProgram;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Laporan puskesmas menurut Permenkes 31/2019: data dasar (tahunan) dan rekap kegiatan bulanan. */
class LaporanController extends Controller
{
    public function dasar(Request $request): View
    {
        return view('laporan.dasar', $this->muatDasar($request) + ['cetak' => false]);
    }

    public function dasarCetak(Request $request): View
    {
        return view('laporan.dasar-cetak', $this->muatDasar($request));
    }

    public function simpanDasar(Request $request): RedirectResponse
    {
        $tahun = $this->tahun($request);
        $kunci = FormulirDataDasar::kunci();
        $data = [];

        foreach ((array) $request->input('data', []) as $k => $nilai) {
            $jenis = $kunci[$k]['j'] ?? null;
            if ($jenis === null) {
                continue;
            }
            $opsi = array_keys($kunci[$k]['o'] ?? []);
            if ($jenis === 'banyak') {
                $nilai = array_values(array_intersect($opsi, array_map('strval', (array) $nilai)));
            } elseif ($jenis === 'pilih') {
                $nilai = in_array((string) $nilai, $opsi, true) ? (string) $nilai : '';
            } elseif ($jenis === 'angka') {
                $nilai = is_numeric($nilai) && $nilai >= 0 ? (string) $nilai : '';
            } else {
                $nilai = mb_substr(trim((string) (is_array($nilai) ? '' : $nilai)), 0, 255);
            }
            $data[$k] = $nilai;
        }

        $masukanRuang = (array) $request->input('ruang', []);
        $ruang = [];
        foreach (FormulirDataDasar::ruang() as $daftar) {
            foreach (array_keys($daftar) as $k) {
                $r = (array) ($masukanRuang[$k] ?? []);
                $ruang[$k] = [
                    'ada' => in_array($r['ada'] ?? '', ['1', '2'], true) ? $r['ada'] : '',
                    'tahun' => preg_match('/^\d{4}$/', (string) ($r['tahun'] ?? '')) ? $r['tahun'] : '',
                    'renovasi' => preg_match('/^\d{4}$/', (string) ($r['renovasi'] ?? '')) ? $r['renovasi'] : '',
                    'kondisi' => in_array($r['kondisi'] ?? '', ['1', '2', '3', '4'], true) ? $r['kondisi'] : '',
                ];
            }
        }

        $laporan = LaporanDataDasar::query()->updateOrCreate(['tahun' => $tahun], ['data' => ['isian' => $data, 'ruang' => $ruang], 'diisi_oleh' => $request->user()->nama]);
        AuditLog::catat('ubah', 'Laporan Data Dasar', (string) $laporan->getKey(), detail: ['tahun' => $tahun]);

        return redirect()->route('laporan.dasar', ['tahun' => $tahun])->with('status', "Laporan data dasar {$tahun} disimpan.");
    }

    public function bulanan(Request $request): View
    {
        return view('laporan.bulanan', ['lap' => LaporanBulanan::hitung($this->bulan($request))]);
    }

    public function bulananCetak(Request $request): View
    {
        return view('laporan.bulanan-cetak', ['lap' => LaporanBulanan::hitung($this->bulan($request)), 'puskesmas' => $request->user()->puskesmas, 'petugas' => $request->user()]);
    }

    public function program(Request $request, string $kunci): View
    {
        return view('laporan.program', $this->muatProgram($request, $kunci));
    }

    public function programCetak(Request $request, string $kunci): View
    {
        return view('laporan.program-cetak', $this->muatProgram($request, $kunci) + ['puskesmas' => $request->user()->puskesmas, 'petugas' => $request->user()]);
    }

    public function mingguan(Request $request): View
    {
        return view('laporan.program', $this->muatMingguan($request));
    }

    public function mingguanCetak(Request $request): View
    {
        return view('laporan.program-cetak', $this->muatMingguan($request) + ['puskesmas' => $request->user()->puskesmas, 'petugas' => $request->user()]);
    }

    public function manual(Request $request, string $kunci): View
    {
        return view('laporan.manual', $this->muatManual($request, $kunci));
    }

    public function manualCetak(Request $request, string $kunci): View
    {
        return view('laporan.manual-cetak', $this->muatManual($request, $kunci) + ['puskesmas' => $request->user()->puskesmas, 'petugas' => $request->user()]);
    }

    public function simpanManual(Request $request, string $kunci): RedirectResponse
    {
        $f = FormulirManual::daftar()[$kunci] ?? abort(404);
        $periode = $this->periodeManual($request, $f['periode']);
        $jumlahKolom = count($f['kolom']);
        $isi = (array) $request->input('isi', []);
        $data = [];

        if ($f['jenis'] === 'daftar') {
            for ($r = 0; $r < $f['baris']; $r++) {
                $baris = array_map(fn ($i) => mb_substr(trim((string) (((array) ($isi[$r] ?? []))[$i] ?? '')), 0, 200), range(0, $jumlahKolom - 1));
                if (array_filter($baris, fn ($v) => $v !== '') !== []) {
                    $data[$r] = $baris;
                }
            }
        } else {
            foreach (array_keys(array_values($f['bagian'])) as $b) {
                foreach (array_keys(array_values($f['bagian'])[$b]) as $r) {
                    foreach (range(0, $jumlahKolom - 1) as $i) {
                        $v = ((array) ($isi["{$b}-{$r}"] ?? []))[$i] ?? '';
                        $v = $f['jenis'] === 'angka' ? (is_numeric($v) && $v >= 0 ? (string) $v : '') : mb_substr(trim((string) $v), 0, 500);
                        if ($v !== '') {
                            $data["{$b}-{$r}"][$i] = $v;
                        }
                    }
                }
            }
        }

        $lap = LaporanManual::query()->updateOrCreate(['formulir' => $kunci, 'periode' => $periode], ['data' => $data, 'diisi_oleh' => $request->user()->nama]);
        AuditLog::catat('ubah', 'Laporan Formulir '.$kunci, (string) $lap->getKey(), detail: ['periode' => $periode]);

        return redirect()->route('laporan.manual', ['kunci' => $kunci, 'periode' => $periode])->with('status', "Formulir {$kunci} periode {$periode} disimpan.");
    }

    /** @return array<string, mixed> */
    private function muatManual(Request $request, string $kunci): array
    {
        $f = FormulirManual::daftar()[$kunci] ?? abort(404);
        $periode = $this->periodeManual($request, $f['periode']);

        return ['kunci' => $kunci, 'f' => $f, 'periode' => $periode, 'data' => LaporanManual::query()->where('formulir', $kunci)->where('periode', $periode)->first()?->data ?? [],
            'daftar' => FormulirManual::daftar(), 'inputPeriode' => ['bulan' => 'month', 'tahun' => 'number', 'tanggal' => 'date'][$f['periode']]];
    }

    private function periodeManual(Request $request, string $jenis): string
    {
        $p = (string) $request->input('periode', '');
        $pola = ['bulan' => '/^\d{4}-(0[1-9]|1[0-2])$/', 'tahun' => '/^\d{4}$/', 'tanggal' => '/^\d{4}-\d{2}-\d{2}$/'][$jenis];
        $awal = ['bulan' => now()->format('Y-m'), 'tahun' => now()->format('Y'), 'tanggal' => now()->toDateString()][$jenis];

        return preg_match($pola, $p) ? $p : $awal;
    }

    /** @return array<string, mixed> */
    private function muatProgram(Request $request, string $kunci): array
    {
        abort_unless(array_key_exists($kunci, LaporanProgram::daftar()), 404);
        $bulan = $this->bulan($request);

        return ['lap' => LaporanProgram::bulanan($kunci, $bulan), 'kunci' => $kunci, 'bulan' => $bulan, 'mingguan' => false,
            'urlCetak' => route('laporan.program.cetak', ['kunci' => $kunci, 'bulan' => $bulan])];
    }

    /** @return array<string, mixed> */
    private function muatMingguan(Request $request): array
    {
        $tahun = $this->tahun($request);
        $minggu = max(1, min(53, (int) $request->input('minggu', now()->isoWeek)));

        return ['lap' => LaporanProgram::mingguan($tahun, $minggu), 'kunci' => '17', 'tahun' => $tahun, 'minggu' => $minggu, 'mingguan' => true,
            'urlCetak' => route('laporan.mingguan.cetak', ['tahun' => $tahun, 'minggu' => $minggu])];
    }

    /** @return array<string, mixed> */
    private function muatDasar(Request $request): array
    {
        $tahun = $this->tahun($request);
        $puskesmas = $request->user()->puskesmas;
        $simpan = LaporanDataDasar::query()->where('tahun', $tahun)->first();
        $isian = $simpan?->data['isian'] ?? [];
        // Isian identitas yang sudah dikenal sistem dipakai sebagai nilai awal.
        $isian += array_filter([
            'id.nama' => $puskesmas->nama, 'id.kode' => $puskesmas->kode_registrasi, 'id.jalan' => $puskesmas->alamat,
            'id.telepon' => $puskesmas->telepon, 'id.email' => $puskesmas->email,
        ]);

        return [
            'tahun' => $tahun, 'bagian' => FormulirDataDasar::bagian(), 'isian' => $isian, 'ruang' => $simpan?->data['ruang'] ?? [],
            'daftarRuang' => FormulirDataDasar::ruang(), 'tersimpan' => $simpan, 'puskesmas' => $puskesmas, 'petugas' => $request->user(),
        ];
    }

    private function tahun(Request $request): int
    {
        $t = (int) $request->input('tahun', now()->year);

        return $t >= 2000 && $t <= 2100 ? $t : (int) now()->year;
    }

    private function bulan(Request $request): string
    {
        $b = (string) $request->query('bulan', now()->format('Y-m'));

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $b) ? $b : now()->format('Y-m');
    }
}
