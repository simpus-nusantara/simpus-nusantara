<?php

namespace App\Bpjs;

use App\Models\Nakes;
use App\Models\Obat;
use App\Models\Poli;
use App\Models\Tarif;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Referensi PCare yang bisa diterapkan ke data master. Data yang kodenya sudah ada tidak diubah. */
class Referensi
{
    /** @var array<string, array{model: class-string<Model>, kode: string, kdBpjs: string, nama: string}> */
    private const JENIS = [
        'poli' => ['model' => Poli::class, 'kode' => 'bpjs', 'kdBpjs' => 'kdPoli', 'nama' => 'nmPoli'],
        'nakes' => ['model' => Nakes::class, 'kode' => 'kode_bpjs', 'kdBpjs' => 'kdDokter', 'nama' => 'nmDokter'],
        'tarif' => ['model' => Tarif::class, 'kode' => 'kode', 'kdBpjs' => 'kdTindakan', 'nama' => 'nmTindakan'],
        'obat' => ['model' => Obat::class, 'kode' => 'kode', 'kdBpjs' => 'kdObat', 'nama' => 'nmObat'],
    ];

    /** @return list<array{kode: string, nama: string, ket: string, ada: bool, data: array<string, mixed>}> */
    public static function ambil(string $jenis, string $q = '', string $tkp = '10'): array
    {
        $def = self::JENIS[$jenis];

        if ($jenis === 'obat' && $q === '') {
            throw new BpjsException('Masukkan kata kunci pencarian obat DPHO terlebih dahulu.');
        }

        $daftar = BpjsClient::buat()->daftar('pcare', match ($jenis) {
            'poli' => 'poli/fktp/0/200',
            'nakes' => 'dokter/0/200',
            'tarif' => 'tindakan/kdTkp/'.rawurlencode($tkp).'/0/200',
            default => 'obat/dpho/'.rawurlencode($q).'/0/200',
        });

        $ada = $def['model']::query()->where('arsip', false)->pluck($def['kode'])->map(fn ($k) => mb_strtolower((string) $k))->flip();
        $hasil = [];

        foreach ($daftar as $item) {
            $kode = Str::limit(trim((string) ($item[$def['kdBpjs']] ?? '')), 20, '');
            $nama = Str::limit(trim((string) ($item[$def['nama']] ?? '')), 120, '');

            if ($kode === '' || $nama === '') {
                continue;
            }

            [$data, $ket] = self::petakan($jenis, $nama, $item);
            $hasil[] = [
                'kode' => $kode,
                'nama' => $nama,
                'ket' => $ket,
                'ada' => $ada->has(mb_strtolower($kode)),
                'data' => ['nama' => $nama, $def['kode'] => $kode, ...$data],
            ];
        }

        return $hasil;
    }

    /** @return array{0: int, 1: int} [ditambahkan, dilewati] */
    public static function terapkan(string $jenis, string $q = '', string $tkp = '10'): array
    {
        $model = self::JENIS[$jenis]['model'];
        $daftar = self::ambil($jenis, $q, $tkp);
        $baru = collect($daftar)->reject(fn (array $r) => $r['ada'])->unique(fn (array $r) => mb_strtolower($r['kode']));
        $baru->each(fn (array $r) => $model::create($r['data']));

        return [$baru->count(), count($daftar) - $baru->count()];
    }

    /**
     * Kolom tambahan untuk data baru, dan keterangan di tabel referensi.
     *
     * @param  array<string, mixed>  $item
     * @return array{0: array<string, mixed>, 1: string}
     */
    private static function petakan(string $jenis, string $nama, array $item): array
    {
        $besar = mb_strtoupper($nama);

        if ($jenis === 'poli') {
            $jenisPoli = match ($item['poliSakit'] ?? null) {
                true => 'Poli Sakit', false => 'Poli Sehat', default => null
            };
            $awalan = mb_strtoupper(mb_substr((string) preg_replace('/^POLI\s+/u', '', $besar), 0, 1));

            return [['awalan' => $awalan, 'jenis' => 'Pelayanan', 'jenis_poli' => $jenisPoli], (string) $jenisPoli];
        }

        if ($jenis === 'nakes') {
            return [['profesi' => str_starts_with($besar, 'DRG') ? 'Dokter Gigi' : 'Dokter Umum'], ''];
        }

        if ($jenis === 'tarif') {
            $tarif = max(0, (int) round((float) ($item['maxTarif'] ?? 0)));

            return [['kategori' => 'Tindakan', 'sarana' => 0, 'pelayanan' => $tarif], 'Maks. Rp '.number_format($tarif, 0, ',', '.')];
        }

        $sediaan = match (true) {
            Str::contains($besar, ['KAPSUL', 'CAPS']) => 'Kapsul',
            Str::contains($besar, ['SIRUP', 'SYR', 'SUSPENSI', 'DROP']) => 'Sirup',
            Str::contains($besar, ['SALEP', 'KRIM', 'CREAM', 'GEL']) => 'Salep',
            Str::contains($besar, ['INJ', 'INFUS', 'AMPUL', 'VIAL']) => 'Injeksi',
            default => 'Tablet',
        };

        // Satuan dan isi tidak dikirim BPJS; dilengkapi petugas lewat form.
        return [['sediaan' => $sediaan, 'tipe' => 'Obat', 'satuan_besar' => '', 'satuan_kecil' => '', 'isi' => 1, 'stok_minimum' => 0], $sediaan];
    }
}
