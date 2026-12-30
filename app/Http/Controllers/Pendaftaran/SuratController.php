<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuratRequest;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\NomorUrut;
use App\Models\Surat;
use App\Models\Wilayah;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Surat keterangan sehat dan sakit pada satu kunjungan. */
class SuratController extends Controller
{
    private const ROMAWI = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public function simpan(SuratRequest $request, string $id): JsonResponse
    {
        $sekarang = now($request->user()->puskesmas->zona_waktu);
        $isian = $request->validated();
        $jenis = $isian['jenis'];

        $surat = DB::transaction(function () use ($id, $jenis, $isian, $sekarang): Surat {
            $kunjungan = Kunjungan::findOrFail($id);
            $surat = Surat::create([
                'kunjungan_id' => $kunjungan->getKey(),
                'nakes_id' => $isian['nakes_id'],
                'jenis' => $jenis,
                'nomor' => sprintf('%03d/%s/%s/%d', NomorUrut::ambil("surat:{$jenis}:{$sekarang->year}"), Surat::JENIS[$jenis][1], self::ROMAWI[$sekarang->month - 1], $sekarang->year),
                'isi' => collect($isian)->except('nakes_id', 'jenis')->all(),
            ]);
            AuditLog::catat('buat', Surat::JENIS[$jenis][0], (string) $surat->getKey(), detail: ['nomor' => $surat->nomor]);

            return $surat;
        });

        return response()->json($surat->baris($request->user()->puskesmas->zona_waktu), 201);
    }

    public function ubah(SuratRequest $request, string $id, string $surat): JsonResponse
    {
        $data = $this->cari($id, $surat);
        $isian = $request->validated();

        DB::transaction(function () use ($data, $isian) {
            $data->update(['nakes_id' => $isian['nakes_id'], 'isi' => collect($isian)->except('nakes_id')->all()]);
            AuditLog::catat('ubah', Surat::JENIS[$data->jenis][0], (string) $data->getKey(), detail: ['nomor' => $data->nomor]);
        });

        return response()->json($data->load('nakes')->baris($request->user()->puskesmas->zona_waktu));
    }

    public function hapus(string $id, string $surat): JsonResponse
    {
        $data = $this->cari($id, $surat);

        DB::transaction(function () use ($data) {
            $data->delete();
            AuditLog::catat('arsip', Surat::JENIS[$data->jenis][0], (string) $data->getKey(), detail: ['nomor' => $data->nomor]);
        });

        return response()->json(['ok' => true]);
    }

    public function cetak(Request $request, string $id, string $surat): View
    {
        $kunjungan = Kunjungan::with('pasien')->findOrFail($id);
        $surat = $this->cari($id, $surat);
        $puskesmas = $request->user()->puskesmas;
        AuditLog::catat('cetak', Surat::JENIS[$surat->jenis][0], (string) $surat->getKey(), detail: ['nomor' => $surat->nomor]);

        return view('pemeriksaan.surat', [
            'kunjungan' => $kunjungan,
            'pasien' => $kunjungan->pasien,
            'surat' => $surat,
            'puskesmas' => $puskesmas,
            'alamat' => collect([$kunjungan->pasien->alamat, Wilayah::lengkap($kunjungan->pasien->wilayah_kode)])->filter()->implode(', '),
            'mulai' => $surat->jenis === 'sakit' ? Carbon::parse($surat->isi['mulai']) : null,
            'tanggal' => $surat->created_at->timezone($puskesmas->zona_waktu),
        ]);
    }

    private function cari(string $kunjunganId, string $id): Surat
    {
        return Surat::with('nakes')->where('kunjungan_id', $kunjunganId)->findOrFail($id);
    }
}
