<?php

namespace App\Http\Requests;

use App\Models\Integrasi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class IntegrasiRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $spec = Integrasi::SPEC[$this->jenis()];

        return [
            'status' => ['required', 'in:Nonaktif,Aktif'],
            'environment' => ['required', Rule::in($spec['environment'])],
            $spec['id'][0] => ['nullable', 'required_if:status,Aktif', 'string', 'max:60'],
            ...array_map(fn () => ['nullable', 'string', 'max:60', 'regex:/^[^\x00-\x1F]*$/'], $spec['tambahan'] ?? []),
            'rahasia' => ['nullable', 'array'],
            'rahasia.*' => ['nullable', 'string', 'max:500', 'regex:/^[^\x00-\x1F]*$/'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->input('status') !== 'Aktif') {
                return;
            }

            $isi = [...(Integrasi::untuk($this->jenis())->rahasia ?? []), ...$this->rahasiaBaru()];

            foreach (Integrasi::SPEC[$this->jenis()]['rahasia'] as $nama => [$label]) {
                if (! in_array($nama, Integrasi::SPEC[$this->jenis()]['opsional'] ?? [], true) && ($isi[$nama] ?? '') === '') {
                    $validator->errors()->add("rahasia.{$nama}", "{$label} wajib diisi bila status Aktif.");
                }
            }
        }];
    }

    public function jenis(): string
    {
        return (string) $this->route('jenis');
    }

    /**
     * Kolom kosong berarti nilai lama dipertahankan.
     *
     * @return array<string, string>
     */
    public function rahasiaBaru(): array
    {
        $dikenal = array_intersect_key((array) $this->input('rahasia', []), Integrasi::SPEC[$this->jenis()]['rahasia']);

        return array_filter($dikenal, fn ($v) => is_string($v) && $v !== '' && $v !== Integrasi::MASK);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        [$kunci, $label] = Integrasi::SPEC[$this->jenis()]['id'];

        return ["{$kunci}.required_if" => "{$label} wajib diisi bila status Aktif."];
    }
}
