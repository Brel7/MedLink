<?php

namespace App\Http\Requests\Referentiel;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PraticienRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'specialite_id' => ['required', 'integer', Rule::exists('specialites', 'id')->where('active', true)],
            'cliniques' => ['required', 'array', 'min:1'],
            'cliniques.*' => ['integer', 'distinct', Rule::exists('cliniques', 'id')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'specialite_id.exists' => 'Choisissez une spécialité active.',
            'cliniques.required' => 'Rattachez le praticien à au moins une clinique.',
            'cliniques.min' => 'Rattachez le praticien à au moins une clinique.',
            'cliniques.*.exists' => 'Cette clinique n’existe pas.',
        ];
    }

    /** @return list<int> Identifiants de cliniques, triés. */
    public function cliniqueIds(): array
    {
        /** @var array<int, int|string> $ids */
        $ids = $this->validated('cliniques');
        $ids = array_values(array_unique(array_map(intval(...), $ids)));
        sort($ids);

        return $ids;
    }
}
