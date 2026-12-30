<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GambarKopRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        // SVG tidak diterima karena bisa membawa skrip.
        return ['upload' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:2048']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'upload.required' => 'Pilih gambar terlebih dahulu.',
            'upload.mimes' => 'Gambar harus berformat PNG atau JPG.',
            'upload.max' => 'Ukuran gambar maksimal 2 MB.',
        ];
    }
}
