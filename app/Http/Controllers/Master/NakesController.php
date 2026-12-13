<?php

namespace App\Http\Controllers\Master;

use App\Http\Requests\PasienRequest;
use App\Models\AuditLog;
use App\Models\Integrasi;
use App\Models\Kunjungan;
use App\Models\Nakes;
use App\Models\Poli;
use App\SatuSehat\Praktisi as Practitioner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class NakesController extends MasterController
{
    public const SLUG = 'nakes';

    public const JUDUL = 'Tenaga Kesehatan';

    protected const HALAMAN = 'Tenaga Kesehatan';

    protected const KELAS = Nakes::class;

    public const EKSPOR = true;

    protected const REFERENSI = 'Dokter';

    protected const UNIK = ['nik', 'str', 'kode_bpjs'];

    protected const GRID = 'grid-cols-[44px_minmax(0,1.6fr)_170px_140px_120px_150px_90px_280px]';

    protected const ARSIP_KATA = 'Nonaktif';

    protected const ARSIP_AKSI = 'Nonaktifkan';

    protected const CATATAN = 'Tenaga kesehatan yang sudah tercatat pada kunjungan tidak bisa dihapus, hanya dinonaktifkan.';

    private const PROFESI = ['Dokter Umum', 'Dokter Gigi', 'Bidan', 'Perawat', 'Apoteker', 'Analis Lab'];

    public function kolom(): array
    {
        return [
            'nama' => ['label' => 'Nama Lengkap & Gelar', 'full' => true, 'ph' => 'mis. dr. Rina Kusuma', 'rules' => ['required', 'string', 'max:120']],
            'nik' => ['label' => 'NIK', 'ph' => '16 digit angka', 'rules' => ['nullable', 'digits:16']],
            'kode_bpjs' => ['label' => 'Kode BPJS', 'ph' => 'mis. 12345 (kode dokter/nakes BPJS)', 'rules' => ['nullable', 'string', 'max:20']],
            'profesi' => $this->pilihan('Profesi', self::PROFESI),
            'str' => ['label' => 'No. STR', 'ph' => 'opsional', 'rules' => ['nullable', 'string', 'max:40']],
            'str_exp' => ['label' => 'Masa Berlaku STR', 'type' => 'date', 'rules' => ['nullable', 'date_format:Y-m-d']],
            'sip' => ['label' => 'No. SIP', 'ph' => 'opsional', 'rules' => ['nullable', 'string', 'max:40']],
            'poli_id' => $this->relasi('Poli Tugas', Poli::class, 'poli_id'),
        ];
    }

    protected function tabel(): array
    {
        return [
            'nama' => ['label' => 'Nama', 'urut' => 'nama'],
            'nik' => ['label' => 'NIK', 'urut' => 'nik'],
            'profesi' => ['label' => 'Profesi', 'urut' => 'profesi'],
            'kode_bpjs' => ['label' => 'Kode BPJS', 'urut' => 'kode_bpjs'],
            'ihs' => ['label' => 'IHS SatuSehat', 'urut' => 'ihs'],
            '_status' => $this->statusKolom(),
        ];
    }

    /** Ambil nomor IHS (ID Practitioner) semua nakes aktif ber-NIK dari SatuSehat. */
    public function sinkronSatuSehat(): RedirectResponse
    {
        $integrasi = Integrasi::untuk('satusehat');

        if (! $integrasi->exists || ($integrasi->pengaturan['status'] ?? '') !== 'Aktif') {
            return back()->with('galat', 'Status SatuSehat masih Nonaktif. Aktifkan di Konfigurasi → Pengaturan → SatuSehat.');
        }

        $nakes = Nakes::where('arsip', false)->whereNotNull('nik')->where('nik', '!=', PasienRequest::TANPA_IDENTITAS)->get();
        $tanpaNik = Nakes::where('arsip', false)->where(fn ($w) => $w->whereNull('nik')->orWhere('nik', PasienRequest::TANPA_IDENTITAS))->count();
        $hasil = Practitioner::ihsDariNik($integrasi, $nakes->pluck('nik')->unique()->values()->all());

        if (isset($hasil['galat'])) {
            return back()->with('galat', 'Sinkronisasi SatuSehat gagal: '.$hasil['galat']);
        }

        $ditemukan = 0;
        DB::transaction(function () use ($nakes, $hasil, &$ditemukan) {
            foreach ($nakes as $n) {
                $ihs = $hasil['ihs'][$n->getAttribute('nik')] ?? null;

                if ($ihs !== null) {
                    $ditemukan++;
                    $n->getAttribute('ihs') !== $ihs && $n->update(['ihs' => $ihs]);
                }
            }
            AuditLog::catat('ubah', 'Nakes', 'ihs', detail: ['sinkron_satusehat' => $ditemukan]);
        });

        $tidak = $nakes->count() - $ditemukan;

        return back()->with('status', "IHS SatuSehat: {$ditemukan} nakes terhubung".($tidak ? ", {$tidak} tidak ditemukan" : '').($tanpaNik ? ", {$tanpaNik} belum punya NIK" : '').'.');
    }

    /** @return array{0: string, 1: array<string, string>} */
    protected function tab(): array
    {
        return ['profesi', array_combine(self::PROFESI, self::PROFESI)];
    }

    /** @return array{0: string, 1: string} */
    protected function tautan(Model $baris): array
    {
        return ['Jadwal', route('master.nakes.jadwal', $baris->getKey())];
    }

    protected function dipakai(Model $baris): bool
    {
        return Kunjungan::where('nakes_id', $baris->getKey())->exists();
    }
}
