<?php

namespace App\Http\Requests\Referentiel;

use App\Models\Specialite;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SpecialiteRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $libelle = $this->input('libelle');

        // Une case décochée n'est pas envoyée : son absence vaut « inactive ».
        $this->merge([
            'libelle' => is_string($libelle) ? trim($libelle) : $libelle,
            'active' => $this->boolean('active'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Specialite|null $specialite */
        $specialite = $this->route('specialite');

        return [
            'libelle' => ['required', 'string', 'max:120', Rule::unique('specialites', 'libelle')->ignore($specialite?->id)],
            // Mêmes bornes que la contrainte en base (CDC §3.4 : règle fixée par la Direction).
            'duree_minutes' => ['required', 'integer', 'between:10,120', 'multiple_of:5'],
            'active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'duree_minutes.between' => 'La durée d’une consultation doit être comprise entre 10 et 120 minutes.',
            'duree_minutes.multiple_of' => 'La durée d’une consultation doit être un multiple de 5 minutes.',
            'libelle.unique' => 'Cette spécialité existe déjà.',
        ];
    }
}
