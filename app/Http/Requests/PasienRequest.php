<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\Rule;

class PasienRequest extends FormRequest
{
    public const TANPA_IDENTITAS = '0000000000000000';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $nik = ['required', 'digits:16'];

        if ($this->input('nik') !== self::TANPA_IDENTITAS) {
            $nik[] = Rule::unique('pasien', 'nik')
                ->where('puskesmas_id', Context::get('puskesmas_id'))
                ->where('arsip', false)
                ->ignore($this->route('id'));
        }

        return [...self::aturan(), 'nik' => $nik];
    }

    /**
     * Aturan isian pasien tanpa pemeriksaan NIK ganda; dipakai juga oleh impor Excel.
     *
     * @return array<string, mixed>
     */
    public static function aturan(): array
    {
        return [
            'nama' => ['required', 'string', 'max:120'],
            'nik' => ['required', 'digits:16'],
            'no_kk' => ['nullable', 'digits:16'],
            'hubungan_keluarga' => ['nullable', Rule::in(['Kepala Keluarga', 'Istri', 'Suami', 'Anak', 'Orang Tua', 'Lainnya'])],
            'no_bpjs' => ['nullable', 'digits:13'],
            'ihs' => ['nullable', 'string', 'max:40'],
            'jk' => ['required', Rule::in(['L', 'P'])],
            'tempat_lahir' => ['required', 'string', 'max:80'],
            'tgl_lahir' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'gol_darah' => ['nullable', Rule::in(['A', 'B', 'AB', 'O'])],
            'alamat' => ['required', 'string', 'max:255'],
            'rt' => ['nullable', 'digits_between:1,3'],
            'rw' => ['nullable', 'digits_between:1,3'],
            'wilayah_kode' => ['required', Rule::exists('wilayah', 'kode')->where('level', 4)],
            'telepon' => ['nullable', 'string', 'max:30'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':Attribute wajib diisi.',
            'digits' => ':Attribute harus :digits digit angka.',
            'digits_between' => ':Attribute harus berupa angka.',
            'nik.unique' => 'NIK sudah terdaftar pada pasien lain.',
            'wilayah_kode.exists' => 'Pilih wilayah sampai desa/kelurahan.',
            'tgl_lahir.before_or_equal' => 'Tanggal lahir tidak boleh di masa depan.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['jk' => 'jenis kelamin', 'tgl_lahir' => 'tanggal lahir', 'no_bpjs' => 'No. BPJS', 'no_kk' => 'No. KK', 'nik' => 'NIK', 'wilayah_kode' => 'wilayah desa/kelurahan', 'tempat_lahir' => 'tempat lahir'];
    }
}
