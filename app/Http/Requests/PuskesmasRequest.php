<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PuskesmasRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:120'],
            'kode_registrasi' => ['nullable', 'string', 'max:20', Rule::unique('puskesmas')->ignore($this->user()?->puskesmas_id)],
            'kode_bpjs' => ['nullable', 'string', 'max:20'],
            'kode_faskes' => ['nullable', 'string', 'max:30'],
            // Jenis ditentukan dari isi berkas; SVG ditolak.
            'logo' => ['nullable', 'file', 'mimetypes:image/png,image/jpeg,image/webp', 'max:1024'],
            'alamat' => ['nullable', 'string', 'max:255'],
            // Level 4 = desa/kelurahan; induknya sudah pasti benar.
            'wilayah_kode' => ['nullable', Rule::exists('wilayah', 'kode')->where('level', 4)],
            'telepon' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'zona_waktu' => ['required', Rule::in(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':Attribute wajib diisi.',
            'unique' => ':Attribute sudah dipakai.',
            'email' => 'Format email tidak valid.',
            'logo.mimetypes' => 'Gunakan gambar PNG, JPEG, atau WebP.',
            'logo.max' => 'Ukuran logo maksimal 1 MB.',
            'wilayah_kode.exists' => 'Pilih sampai desa/kelurahan.',
        ];
    }
}
