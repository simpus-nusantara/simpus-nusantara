<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnjunganAmbilRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Poli milik puskesmas lain dan poli tutup ditolak di controller.
            'poli_id' => ['required', 'uuid'],
            'jaminan' => ['required', Rule::in(['Umum', 'BPJS'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['poli_id.*' => 'Pilih poli tujuan.', 'jaminan.*' => 'Pilih penjamin.'];
    }
}
