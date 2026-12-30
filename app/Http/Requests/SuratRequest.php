<?php

namespace App\Http\Requests;

use App\Models\Surat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\Rule;

class SuratRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Jenis surat yang sudah terbit tidak bisa diganti.
        $jenis = $this->route('surat') ? Surat::findOrFail($this->route('surat'))->jenis : $this->input('jenis');

        return [
            ...($this->route('surat') ? [] : ['jenis' => ['required', Rule::in(array_keys(Surat::JENIS))]]),
            'nakes_id' => ['required', Rule::exists('nakes', 'id')->where('puskesmas_id', Context::get('puskesmas_id'))->where('arsip', false)],
            ...($jenis === 'sakit' ? [
                'mulai' => ['required', 'date_format:Y-m-d'],
                'hari' => ['required', 'integer', 'min:1', 'max:90'],
                'pekerjaan' => ['nullable', 'string', 'max:120'],
                'catatan' => ['nullable', 'string', 'max:300'],
            ] : [
                'keperluan' => ['required', 'string', 'max:150'],
                'hasil' => ['required', Rule::in(['Sehat', 'Tidak Sehat'])],
                'tinggi_badan' => ['nullable', 'numeric', 'min:30', 'max:250'],
                'berat_badan' => ['nullable', 'numeric', 'min:1', 'max:400'],
                'tekanan_darah' => ['nullable', 'regex:/^\d{2,3}\/\d{2,3}$/'],
                'buta_warna' => ['nullable', Rule::in(Surat::BUTA_WARNA)],
                'catatan' => ['nullable', 'string', 'max:300'],
            ]),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':Attribute wajib diisi.',
            'exists' => ':Attribute tidak valid.',
            'regex' => 'Tekanan darah ditulis seperti 120/80.',
            'min' => ':Attribute minimal :min.',
            'max' => ':Attribute maksimal :max.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['nakes_id' => 'dokter pemeriksa', 'mulai' => 'tanggal mulai istirahat', 'hari' => 'lama istirahat'];
    }
}
