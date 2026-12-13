<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\Rule;

class KunjunganRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $aktif = fn (string $tabel) => Rule::exists($tabel, 'id')
            ->where('puskesmas_id', Context::get('puskesmas_id'))
            ->where('arsip', false);

        return [
            // Satu registrasi bisa ke beberapa poli sekaligus; dokter ditentukan per poli, keluhan diisi sekali.
            'items' => ['required', 'array', 'min:1', 'max:6'],
            'items.*.poli_id' => ['required', 'distinct', $aktif('poli')->where('jenis', 'Pelayanan')],
            'items.*.nakes_id' => ['nullable', $aktif('nakes')],
            'keluhan' => ['required', 'string', 'max:500'],
            'jaminan' => ['required', Rule::in(['Umum', 'BPJS'])],
            // Pendaftaran susulan boleh, tanggal yang akan datang tidak.
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now($this->user()?->puskesmas->zona_waktu)->toDateString()],
            'no_bpjs' => ['nullable', 'required_if:jaminan,BPJS', 'digits:13'],
            'pj_nama' => ['nullable', 'string', 'max:120'],
            'pj_hubungan' => ['nullable', 'string', 'max:30'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['required' => ':Attribute wajib diisi.', 'exists' => ':Attribute tidak valid.', 'items.*.poli_id.distinct' => 'Poli tidak boleh dipilih dua kali.',
            'items.required' => 'Pilih minimal satu poli tujuan.',
            'tanggal.before_or_equal' => 'Tanggal kunjungan tidak boleh melewati hari ini.',
            'no_bpjs.required_if' => 'Penjamin BPJS: isi 13 digit No. Kartu BPJS.',
            'no_bpjs.digits' => 'Penjamin BPJS: isi 13 digit No. Kartu BPJS.'];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['items.*.poli_id' => 'poli', 'items.*.nakes_id' => 'tenaga kesehatan', 'keluhan' => 'keluhan'];
    }
}
