<?php

namespace App\Http\Requests\Administration;

use Illuminate\Foundation\Http\FormRequest;

/** Nouveau dossier patient (ADM-04) : identité contrôlée sur pièce, téléphone tunisien facultatif. */
class DossierPatientRequest extends FormRequest
{
    /** 8 chiffres, indicatif +216 facultatif, espaces tolérés entre les groupes. */
    public const TELEPHONE = '/^(\+216 ?)?[0-9]{2} ?[0-9]{3} ?[0-9]{3}$/';

    protected function prepareForValidation(): void
    {
        foreach (['nom', 'prenom', 'telephone'] as $champ) {
            $valeur = $this->input($champ);
            if (is_string($valeur)) {
                $this->merge([$champ => trim($valeur) === '' ? null : trim($valeur)]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:100'],
            'prenom' => ['required', 'string', 'max:100'],
            'date_naissance' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            'telephone' => ['nullable', 'string', 'regex:'.self::TELEPHONE],
            'identite_controlee' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'identite_controlee.accepted' => 'Contrôlez la pièce d’identité avant de créer le dossier.',
            'telephone.regex' => 'Saisissez un numéro tunisien à 8 chiffres, par exemple +216 22 333 444.',
            'date_naissance.before_or_equal' => 'La date de naissance ne peut pas être dans le futur.',
        ];
    }
}
