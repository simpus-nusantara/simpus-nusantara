<?php

namespace App\Http\Controllers\Pendaftaran;

use App\Enums\TahapKunjungan;
use App\Http\Controllers\Controller;
use App\Http\Requests\AsesmenRequest;
use App\Jobs\KirimPcareJob;
use App\Jobs\KirimSatuSehatJob;
use App\Models\Asesmen;
use App\Models\AuditLog;
use App\Models\Kunjungan;
use App\Models\Nakes;
use App\Models\Wilayah;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Asesmen keperawatan (tanda-tanda vital) setelah pasien dipanggil ke asesmen. */
class AsesmenController extends Controller
{
    public function edit(string $id): View|RedirectResponse
    {
        $kunjungan = Kunjungan::with('pasien', 'poli', 'registrasi.antrean.poli')->findOrFail($id);

        if ($kunjungan->tahap !== TahapKunjungan::Asesmen) {
            return redirect()->route('modul.antrean')->with('galat', 'Kunjungan ini tidak sedang menunggu asesmen.');
        }

        $pasien = $kunjungan->pasien;
        $sebelumnya = Asesmen::query()->where('pasien_id', $pasien->getKey())->latest()->first(Asesmen::TTV);

        return view('pendaftaran.asesmen', [
            'kunjungan' => $kunjungan,
            'registrasi' => $kunjungan->registrasi,
            'pasien' => $pasien,
            'alamat' => collect([$pasien->alamat, Wilayah::lengkap($pasien->wilayah_kode)])->filter()->implode(', '),
            'awal' => Asesmen::query()->where('registrasi_id', $kunjungan->getAttribute('registrasi_id'))->first()?->only([...Asesmen::TTV, 'catatan']) ?? [],
            'sebelumnya' => $sebelumnya?->toArray() ?? [],
        ]);
    }

    public function update(AsesmenRequest $request, string $id): RedirectResponse
    {
        $disimpan = DB::transaction(function () use ($request, $id): bool {
            $kunjungan = Kunjungan::lockForUpdate()->findOrFail($id);

            if ($kunjungan->tahap !== TahapKunjungan::Asesmen) {
                return false;
            }

            $isi = $request->safe()->except('keluhan');
            $nakesId = $request->user()?->nama ? Nakes::query()->where('nama', $request->user()->nama)->value('id') : null;
            Asesmen::updateOrCreate(
                ['registrasi_id' => $kunjungan->getAttribute('registrasi_id')],
                ['pasien_id' => $kunjungan->getAttribute('pasien_id'), 'nakes_id' => $nakesId, ...$isi],
            );

            // Tanda vital berlaku untuk seluruh registrasi: semua antrean poli yang menunggu asesmen ikut maju.
            $antrean = Kunjungan::lockForUpdate()->where('registrasi_id', $kunjungan->getAttribute('registrasi_id'))->where('tahap', TahapKunjungan::Asesmen)->get();
            foreach ($antrean as $k) {
                // Keluhan dari pendaftaran boleh dilengkapi perawat saat asesmen.
                $k->update(['tahap' => TahapKunjungan::Menunggu, 'keluhan' => $request->validated('keluhan')]);
                AuditLog::catat('ubah', 'Kunjungan', (string) $k->getKey(), detail: ['tahap' => TahapKunjungan::Menunggu->value, 'asesmen' => true]);
                KirimSatuSehatJob::jadwalkan($k);
                KirimPcareJob::jadwalkan($k);
            }

            return true;
        });

        return $disimpan
            ? redirect()->route('modul.antrean', ['tab' => 3])->with('status', 'Asesmen tersimpan. Pasien menunggu dokter.')
            : redirect()->route('modul.antrean')->with('galat', 'Status kunjungan sudah berubah. Periksa daftar terbaru.');
    }
}
