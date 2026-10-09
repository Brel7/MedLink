<?php

namespace App\Http\Requests\Activation;

use Illuminate\Foundation\Http\FormRequest;

class VerifyCodeRequest extends FormRequest
{
    /**
     * La date et le code sont contrôlés par le service, pour que l'erreur reste neutre.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'record_number' => ['required', 'string', 'max:32'],
            'birth_date' => ['required', 'string', 'max:32'],
            'code' => ['required', 'string', 'max:32'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'record_number' => 'numéro de dossier',
            'birth_date' => 'date de naissance',
            'code' => 'code d’activation',
        ];
    }
}
