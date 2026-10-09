<?php

namespace App\Http\Requests\Referentiel;

use App\Models\Clinique;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFermetureRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Clinique $clinique */
        $clinique = $this->route('clinique');

        return [
            'date' => [
                'required', 'date_format:Y-m-d', 'after_or_equal:today',
                Rule::unique('fermetures', 'date')->where('clinique_id', $clinique->id),
            ],
            'libelle' => ['required', 'string', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'date.after_or_equal' => 'Une fermeture ne peut pas être ajoutée dans le passé.',
            'date.unique' => 'Cette clinique est déjà fermée ce jour-là.',
        ];
    }
}
