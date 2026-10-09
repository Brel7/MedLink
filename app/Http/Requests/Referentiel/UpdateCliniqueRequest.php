<?php

namespace App\Http\Requests\Referentiel;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCliniqueRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $couleur = $this->input('couleur');

        $this->merge([
            'couleur' => is_string($couleur) ? strtoupper(trim($couleur)) : $couleur,
            'active' => $this->boolean('active'),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:120'],
            'ville' => ['required', 'string', 'max:120'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'couleur' => ['required', 'regex:/^#[0-9A-F]{6}$/'],
            'active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['couleur.regex' => 'La couleur doit être au format #RRGGBB.'];
    }
}
