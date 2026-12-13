<?php

namespace App\Http\Requests;

use App\Models\Asesmen;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AsesmenRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'suhu' => ['required', 'numeric', 'between:25,45'],
            'saturasi_oksigen' => ['nullable', 'integer', 'between:0,100'],
            'kesadaran' => ['required', Rule::in(Asesmen::KESADARAN)],
            'tinggi_badan' => ['required', 'numeric', 'between:30,250'],
            'berat_badan' => ['required', 'numeric', 'between:2,300'],
            'lingkar_perut' => ['nullable', 'numeric', 'between:25,300'],
            'sistole' => ['required', 'integer', 'between:40,250'],
            'diastole' => ['required', 'integer', 'between:30,180'],
            'respiratory_rate' => ['required', 'integer', 'between:5,70'],
            'heart_rate' => ['required', 'integer', 'between:30,160'],
            'catatan' => ['nullable', 'string', 'max:500'],
            'keluhan' => ['required', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'saturasi_oksigen' => 'saturasi oksigen', 'tinggi_badan' => 'tinggi badan', 'berat_badan' => 'berat badan',
            'lingkar_perut' => 'lingkar perut', 'respiratory_rate' => 'respiratory rate', 'heart_rate' => 'heart rate',
        ];
    }
}
