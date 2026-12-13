<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfilRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($this->user()?->getKey())],
            // Perubahan apa pun harus dikonfirmasi dengan password yang sedang dipakai.
            'password_lama' => ['required', 'current_password'],
            'password' => ['nullable', 'string', 'min:8', 'max:128', 'confirmed', 'different:password_lama'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':Attribute wajib diisi.',
            'unique' => ':Attribute sudah dipakai.',
            'email.email' => 'Format email tidak valid.',
            'current_password' => 'Password saat ini salah.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak sama.',
            'password.different' => 'Password baru harus berbeda dari password saat ini.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['password_lama' => 'password saat ini', 'password' => 'password baru'];
    }
}
