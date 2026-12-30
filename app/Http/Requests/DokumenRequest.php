<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DokumenRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['kop_surat' => ['nullable', 'string', 'max:100000']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['kop_surat.max' => 'Isi kop surat terlalu panjang. Unggah gambar lewat tombol gambar, jangan ditempel langsung.'];
    }
}
