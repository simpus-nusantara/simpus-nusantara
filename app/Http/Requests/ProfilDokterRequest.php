<?php

namespace App\Http\Requests;

use App\Models\Nakes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\Rule;

class ProfilDokterRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $unik = Rule::unique('nakes')->where('puskesmas_id', Context::get('puskesmas_id'))->where('arsip', false)
            ->ignore(Nakes::milik($this->user())?->getKey());

        return [
            'nama' => ['required', 'string', 'max:120'],
            'nik' => ['nullable', 'digits:16', $unik],
            'str' => ['nullable', 'string', 'max:40', $unik],
            'str_exp' => ['nullable', 'date_format:Y-m-d'],
            'sip' => ['nullable', 'string', 'max:40'],
            'sip_mulai' => ['nullable', 'date_format:Y-m-d'],
            'sip_akhir' => ['nullable', 'date_format:Y-m-d', ...($this->filled('sip_mulai') ? ['after_or_equal:sip_mulai'] : [])],
            'icare_username' => ['nullable', 'string', 'max:100'],
            'icare_password' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':Attribute wajib diisi.',
            'unique' => ':Attribute sudah dipakai data lain.',
            'digits' => ':Attribute harus :digits digit angka.',
            'max' => ':Attribute maksimal :max karakter.',
            'date_format' => ':Attribute harus berupa tanggal yang valid.',
            'after_or_equal' => ':Attribute tidak boleh sebelum tanggal mulai.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['nik' => 'NIK', 'str' => 'No. STR', 'sip_akhir' => 'tanggal berakhir SIP'];
    }
}
