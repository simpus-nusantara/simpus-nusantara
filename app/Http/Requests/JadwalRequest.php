<?php

namespace App\Http\Requests;

use App\Models\Nakes;
use App\Models\Poli;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class JadwalRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $nakes = Nakes::findOrFail((string) $this->route('id'));
        // Poli yang diarsipkan hanya boleh bila sudah ada di jadwal nakes ini.
        $poli = Poli::query()
            ->where(fn ($w) => $w->where('arsip', false)->orWhereIn('id', $nakes->jadwal()->pluck('poli_id')))
            ->pluck('id')->all();

        return [
            'jadwal' => ['array', 'max:70'],
            'jadwal.*.poli_id' => ['required', Rule::in($poli)],
            'jadwal.*.hari' => ['required', 'integer', 'between:1,7'],
            'jadwal.*.mulai' => ['required', 'date_format:H:i'],
            'jadwal.*.selesai' => ['required', 'date_format:H:i', 'after:jadwal.*.mulai'],
            'jadwal.*.kuota' => ['required', 'integer', 'between:0,999'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => 'Semua isian sesi wajib diisi.',
            'jadwal.*.poli_id.in' => 'Poli tidak valid.',
            'jadwal.*.selesai.after' => 'Jam selesai harus setelah jam mulai.',
            'jadwal.*.kuota.between' => 'Kuota 0–999.',
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Tumpang tindih hanya dilarang di poli yang sama pada hari yang sama.
            $sesi = (new Collection((array) $this->input('jadwal', [])))->groupBy(fn (array $s) => $s['hari'].'|'.$s['poli_id']);

            foreach ($sesi as $grup) {
                $akhir = '';

                foreach ($grup->sortBy('mulai') as $s) {
                    if ($s['mulai'] < $akhir) {
                        $validator->errors()->add('jadwal', 'Sesi pada hari dan poli yang sama tidak boleh tumpang tindih.');

                        return;
                    }
                    $akhir = $s['selesai'];
                }
            }
        }];
    }
}
