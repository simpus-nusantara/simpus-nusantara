<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AnjunganCekRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['nomor' => preg_replace('/[\s.\-]/', '', $this->string('nomor')->toString())]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // 13 angka = kartu BPJS, 16 angka = NIK. NIK nol semua dipakai pasien tanpa identitas.
        return ['nomor' => ['required', 'regex:/^(\d{13}|\d{16})$/', 'not_in:0000000000000,0000000000000000']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['*' => 'Masukkan 16 angka NIK atau 13 angka nomor kartu BPJS.'];
    }
}
