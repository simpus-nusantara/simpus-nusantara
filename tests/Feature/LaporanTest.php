<?php

use App\Enums\Peran;
use App\Enums\TahapKunjungan;
use App\Models\Kunjungan;
use App\Models\LaporanDataDasar;
use App\Models\Pasien;
use App\Models\Pemeriksaan;
use App\Models\Poli;
use App\Models\Registrasi;
use App\Models\User;
use App\Support\LaporanBulanan;
use Illuminate\Support\Facades\Context;

beforeEach(function () {
    $this->withoutVite();
    $this->kepala = User::factory()->create(['peran' => Peran::Kepala]);
    $this->actingAs($this->kepala)->withSession(['masuk_pada' => now()->timestamp]);
    Context::add('puskesmas_id', $this->kepala->puskesmas_id);
});

function kunjunganLaporan(string $tanggal, string $jk, string $lahir, string $poli, string $jaminan = 'Umum', string $tahap = 'selesai', array $diagnosa = [], ?string $lab = null, string $rm = 'RM-1'): Kunjungan
{
    $poli = Poli::firstOrCreate(['nama' => $poli], ['awalan' => substr($poli, -1), 'jenis' => 'Pelayanan', 'jenis_poli' => 'Poli Sakit']);
    $pasien = Pasien::firstOrCreate(['no_rm' => $rm], ['nama' => "Pasien {$rm}", 'jk' => $jk, 'tgl_lahir' => $lahir, 'jaminan' => $jaminan]);
    $reg = Registrasi::create(['pasien_id' => $pasien->id, 'tanggal' => $tanggal, 'no_registrasi' => 'REG-'.uniqid(), 'jaminan' => $jaminan, 'pj_nama' => 'x', 'pj_hubungan' => 'Pasien Sendiri']);
    $k = Kunjungan::create(['registrasi_id' => $reg->id, 'pasien_id' => $pasien->id, 'poli_id' => $poli->id, 'tanggal' => $tanggal, 'no_antrean' => 'A-'.random_int(100, 999),
        'jaminan' => $jaminan, 'keluhan' => 'x', 'tahap' => TahapKunjungan::from($tahap), 'pj_nama' => 'x', 'pj_hubungan' => 'Pasien Sendiri', 'lab_permintaan' => $lab]);
    Pemeriksaan::create(['kunjungan_id' => $k->id, 'pasien_id' => $pasien->id, 'keluhan_utama' => 'x', 'diagnosa' => $diagnosa, 'resep' => [], 'tindakan' => []]);

    return $k;
}

test('rekap bulanan menghitung kunjungan, pasien baru, umur, dan 10 besar penyakit', function () {
    $isma = [['kode' => 'J00', 'nama' => 'Common cold', 'jenis' => 'Primer'], ['kode' => 'R50', 'nama' => 'Demam', 'jenis' => 'Sekunder']];
    kunjunganLaporan('2026-11-03', 'L', '2020-01-01', 'Poli Umum', 'Umum', 'selesai', $isma, null, 'RM-1');
    kunjunganLaporan('2026-11-10', 'L', '2020-01-01', 'Poli Umum', 'Umum', 'selesai', $isma, null, 'RM-1');
    kunjunganLaporan('2026-11-11', 'P', '1960-01-01', 'Poli Gigi', 'BPJS', 'selesai', [['kode' => 'K02', 'nama' => 'Karies', 'jenis' => 'Primer']], null, 'RM-2');
    kunjunganLaporan('2026-11-12', 'P', '1960-01-01', 'Poli Umum', 'BPJS', 'batal', [], null, 'RM-3');
    kunjunganLaporan('2026-11-12', 'P', '1960-01-01', 'Poli Umum', 'BPJS', 'selesai', [], '1', 'RM-2');
    kunjunganLaporan('2026-10-30', 'L', '1990-01-01', 'Poli Umum', 'Umum', 'selesai', [], null, 'RM-4');

    $lap = LaporanBulanan::hitung('2026-11');

    expect($lap['total'])->toBe(3)->and($lap['pasien'])->toBe(2)->and($lap['baru'])->toBe(2)->and($lap['lama'])->toBe(0)
        ->and($lap['laki'])->toBe(2)->and($lap['perempuan'])->toBe(1)->and($lap['umum'])->toBe(2)->and($lap['bpjs'])->toBe(1)
        ->and($lap['per_poli']['Poli Umum']['total'])->toBe(2)->and($lap['per_poli']['Poli Gigi']['total'])->toBe(1)
        ->and($lap['umur']['1-4 th'])->toBe(['L' => 0, 'P' => 0])
        ->and($lap['umur']['5-14 th']['L'])->toBe(2)->and($lap['umur']['≥ 60 th']['P'])->toBe(1)
        ->and($lap['penunjang']['lab'])->toBe(1)
        ->and($lap['penyakit'][0])->toMatchArray(['kode' => 'J00', 'total' => 2])->and($lap['penyakit'])->toHaveCount(2)
        ->and($lap['harian'][3])->toBe(1);

    expect(LaporanBulanan::hitung('2026-10')['total'])->toBe(1)->and(LaporanBulanan::hitung('2026-10')['baru'])->toBe(1);
});

test('rekap bulanan memisahkan pasien lama (kunjungan pertama sebelum bulan itu)', function () {
    kunjunganLaporan('2026-10-05', 'L', '1990-01-01', 'Poli Umum', 'Umum', 'selesai', [], null, 'RM-9');
    kunjunganLaporan('2026-11-05', 'L', '1990-01-01', 'Poli Umum', 'Umum', 'selesai', [], null, 'RM-9');

    expect(LaporanBulanan::hitung('2026-11'))->toMatchArray(['baru' => 0, 'lama' => 1]);
});

test('halaman rekap bulanan dan cetak dapat dibuka kepala puskesmas', function () {
    kunjunganLaporan('2026-11-03', 'L', '2020-01-01', 'Poli Umum', 'Umum', 'selesai', [['kode' => 'J00', 'nama' => 'Common cold', 'jenis' => 'Primer']]);

    $this->get('/modul/laporan')->assertOk()->assertSee('Formulir 1');
    $this->get('/laporan/bulanan?bulan=2026-11')->assertOk()->assertSee('November 2026')->assertSee('Common cold');
    $this->get('/laporan/bulanan/cetak?bulan=2026-11')->assertOk()->assertSee('Rekap Kegiatan Puskesmas Bulanan')->assertSee('Kepala Puskesmas');
    $this->get('/laporan/bulanan?bulan=salah')->assertOk();
});

test('data dasar disimpan per tahun, dibersihkan, dan bisa dicetak', function () {
    $this->get('/laporan/data-dasar?tahun=2026')->assertOk()->assertSee('Formulir 1')->assertSee($this->kepala->puskesmas->nama);

    $this->put('/laporan/data-dasar', [
        'tahun' => 2026,
        'data' => ['wk.penduduk' => '12500', 'wk.luas' => 'abc', 'id.akreditasi' => '9', 'bg.lokasi' => ['1', '7'], 'palsu.kunci' => 'x', 'id.jalan' => 'Jl. Merdeka'],
        'ruang' => ['r.tunggu' => ['ada' => '1', 'tahun' => '2010', 'renovasi' => 'x', 'kondisi' => '2']],
    ])->assertRedirect('/laporan/data-dasar?tahun=2026');

    $isi = LaporanDataDasar::where('tahun', 2026)->firstOrFail();
    expect($isi->data['isian'])->toMatchArray(['wk.penduduk' => '12500', 'wk.luas' => '', 'id.akreditasi' => '', 'bg.lokasi' => ['1'], 'id.jalan' => 'Jl. Merdeka'])
        ->and($isi->data['isian'])->not->toHaveKey('palsu.kunci')
        ->and($isi->data['ruang']['r.tunggu'])->toEqual(['ada' => '1', 'tahun' => '2010', 'renovasi' => '', 'kondisi' => '2'])
        ->and($isi->diisi_oleh)->toBe($this->kepala->nama);

    $this->put('/laporan/data-dasar', ['tahun' => 2026, 'data' => ['wk.penduduk' => '13000']]);
    expect(LaporanDataDasar::count())->toBe(1)->and(LaporanDataDasar::first()->data['isian']['wk.penduduk'])->toBe('13000');

    $this->get('/laporan/data-dasar/cetak?tahun=2026')->assertOk()->assertSee('Laporan Tahunan Data Dasar Puskesmas')->assertSee('13000');
});

test('modul laporan hanya untuk peran yang berhak', function () {
    $loket = User::factory()->create(['peran' => Peran::Loket]);
    $this->actingAs($loket)->get('/laporan/bulanan')->assertForbidden();
    $this->actingAs($loket)->get('/laporan/data-dasar')->assertForbidden();
});

test('formulir program: kesakitan, terbanyak, kematian, pelayanan, dan mingguan', function () {
    $k = kunjunganLaporan('2026-11-03', 'L', '2020-01-01', 'Poli Umum', 'BPJS', 'selesai', [['kode' => 'A09', 'nama' => 'Diare', 'jenis' => 'Primer']], null, 'RM-1');
    kunjunganLaporan('2026-11-10', 'L', '2020-01-01', 'Poli Umum', 'BPJS', 'selesai', [['kode' => 'A09', 'nama' => 'Diare', 'jenis' => 'Primer']], null, 'RM-1');
    kunjunganLaporan('2026-11-11', 'P', '1950-01-01', 'Poli Gigi', 'Umum', 'selesai', [['kode' => 'K02', 'nama' => 'Karies', 'jenis' => 'Primer']], null, 'RM-2')
        ->pemeriksaan->update(['status_pulang' => 'Meninggal']);
    kunjunganLaporan('2026-11-12', 'P', '1990-01-01', 'Poli Umum', 'Umum', 'selesai', [['kode' => 'R50', 'nama' => 'Demam', 'jenis' => 'Primer']], null, 'RM-3');

    $umum = App\Support\LaporanProgram::bulanan('11', '2026-11');
    expect(collect($umum['baris'])->pluck(0)->all())->toBe(['A09'])
        ->and($umum['baris'][0])->toContain(1)->and($umum['baris'][0][2 + 4])->toBe(1) // 5-9 th (umur 6), hanya kasus baru
        ->and(array_slice($umum['baris'][0], -6))->toBe([1, 0, 1, 1, 0, 1]);

    expect(collect(App\Support\LaporanProgram::bulanan('12', '2026-11')['baris'])->pluck(0)->all())->toBe(['R50'])
        ->and(collect(App\Support\LaporanProgram::bulanan('13', '2026-11')['baris'])->pluck(0)->all())->toBe(['K02']);

    $top = App\Support\LaporanProgram::bulanan('14', '2026-11');
    expect($top['baris'][0])->toBe([1, 'A09', 'Diare', 1, 1, 2]);

    $mati = App\Support\LaporanProgram::bulanan('15', '2026-11');
    expect($mati['baris'])->toHaveCount(1)->and($mati['baris'][0][2])->toBe('76 th / P')->and($mati['baris'][0][5])->toBe('K02');

    $pel = App\Support\LaporanProgram::bulanan('10', '2026-11');
    expect($pel['baris'][1])->toBe(['Jumlah kunjungan puskesmas (baru dan lama)', 3, 1])->and($pel['baris'][2][1] + $pel['baris'][2][2])->toBe(2);

    $mgg = App\Support\LaporanProgram::mingguan(2026, 45); // 2-8 Nov 2026
    expect(collect($mgg['baris'])->firstWhere(0, 'Diare'))->toBe(['Diare', 'A0[0-9]', 1, 0]);

    foreach (['10', '11', '14', '15', '16'] as $f) {
        $this->get("/laporan/program/{$f}?bulan=2026-11")->assertOk();
        $this->get("/laporan/program/{$f}/cetak?bulan=2026-11")->assertOk()->assertSee('Kepala Puskesmas');
    }
    $this->get('/laporan/program/99')->assertNotFound();
    $this->get('/laporan/mingguan?tahun=2026&minggu=45')->assertOk()->assertSee('Diare');
    $this->get('/laporan/mingguan/cetak?tahun=2026&minggu=45')->assertOk();
});

test('formulir isian manual disimpan per periode, dibersihkan, dan dapat dicetak', function () {
    $this->get('/laporan/formulir/4?periode=2026-11')->assertOk()->assertSee('Program Gizi')->assertSee('Jumlah kunjungan K4 ibu hamil');
    foreach (array_keys(App\Support\FormulirManual::daftar()) as $k) {
        $this->get("/laporan/formulir/{$k}")->assertOk();
        $this->get("/laporan/formulir/{$k}/cetak")->assertOk()->assertSee('Kepala Puskesmas');
    }

    $this->put('/laporan/formulir/4', ['periode' => '2026-11', 'isi' => ['0-0' => ['120'], '0-1' => ['abc'], '9-9' => ['5']]])->assertRedirect('/laporan/formulir/4?periode=2026-11');
    $isi = App\Models\LaporanManual::where('formulir', '4')->where('periode', '2026-11')->firstOrFail();
    expect($isi->data)->toEqual(['0-0' => ['120']]);

    $this->put('/laporan/formulir/4', ['periode' => '2026-11', 'isi' => ['0-0' => ['130']]]);
    expect(App\Models\LaporanManual::count())->toBe(1);
    $this->get('/laporan/formulir/4/cetak?periode=2026-11')->assertSee('130');

    $this->put('/laporan/formulir/5', ['periode' => '2026-11', 'isi' => ['1-2' => ['4', '6']]]);
    expect(App\Models\LaporanManual::where('formulir', '5')->first()->data)->toEqual(['1-2' => ['4', '6']]);

    $this->put('/laporan/formulir/19', ['periode' => '2026-11', 'isi' => [0 => ['Bayi A', 'L'], 3 => ['', '']]]);
    expect(App\Models\LaporanManual::where('formulir', '19')->first()->data[0][0])->toBe('Bayi A')->and(App\Models\LaporanManual::where('formulir', '19')->first()->data)->toHaveCount(1);

    $this->put('/laporan/formulir/18', ['periode' => '2026-11-05', 'isi' => ['0-3' => ['12']]]);
    expect(App\Models\LaporanManual::where('formulir', '18')->first()->data['0-3'][0])->toBe('12');
    $this->get('/laporan/formulir/99')->assertNotFound();
});
