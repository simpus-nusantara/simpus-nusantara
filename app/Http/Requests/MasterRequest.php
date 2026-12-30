<?php

namespace App\Http\Requests;

use App\Http\Controllers\Master\MasterController;
use Illuminate\Foundation\Http\FormRequest;

/** Aturan diambil dari definisi kolom milik controller rute ini. */
class MasterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('awalan'))) {
            $this->merge(['awalan' => mb_strtoupper($this->input('awalan'))]);
        }

        // Email masuk dibandingkan dalam huruf kecil.
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower($this->input('email'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var MasterController $controller */
        $controller = $this->route()?->getController();

        return $controller->aturan((string) $this->route('id') ?: null);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        /** @var MasterController $controller */
        $controller = $this->route()?->getController();

        return array_map(fn (array $kolom) => $kolom['label'], $controller->kolom());
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':Attribute wajib diisi.',
            'unique' => ':Attribute sudah dipakai data lain.',
            'max' => ':Attribute maksimal :max karakter.',
            'digits' => ':Attribute harus :digits digit angka.',
            'integer' => ':Attribute harus berupa angka bulat.',
            'min' => ':Attribute minimal :min.',
            'in' => ':Attribute tidak valid.',
            'exists' => ':Attribute tidak valid.',
            'after_or_equal' => ':Attribute tidak boleh sebelum tanggal mulai.',
            'required_with' => ':Attribute wajib diisi untuk membuat akun login.',
            'email' => 'Format email tidak valid.',
            'password.min' => 'Password minimal 6 karakter.',
            'date_format' => ':Attribute harus berupa tanggal yang valid.',
        ];
    }
}
