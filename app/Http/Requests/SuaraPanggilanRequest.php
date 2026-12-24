<?php

namespace App\Http\Requests;

use App\Models\Puskesmas;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SuaraPanggilanRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['suara_panggilan' => ['required', Rule::in(array_keys(Puskesmas::SUARA_PANGGILAN))]];
    }
}
