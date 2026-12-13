<?php

namespace App\Http\Requests;

use App\Enums\Peran;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PenggunaRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'username' => mb_strtolower((string) $this->input('username')),
            'email' => mb_strtolower((string) $this->input('email')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $id = $this->route('id');

        return [
            'nama' => ['required', 'string', 'max:120'],
            'username' => ['required', 'regex:/^[a-z0-9._-]{3,32}$/', Rule::unique('users')->ignore($id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($id)],
            'peran' => ['required', Rule::enum(Peran::class)],
            'password' => ['nullable', 'string', 'min:6', 'max:128'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':Attribute wajib diisi.',
            'unique' => ':Attribute sudah dipakai.',
            'email' => 'Format email tidak valid.',
            'password.min' => 'Password minimal 6 karakter.',
            'username.regex' => 'Username 3–32 karakter: huruf kecil, angka, titik, garis bawah, atau strip.',
        ];
    }
}
