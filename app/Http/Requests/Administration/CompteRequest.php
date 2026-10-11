<?php

namespace App\Http\Requests\Administration;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

/** Nouveau compte du personnel (ADM-02) : un email déjà utilisé est refusé quelle que soit sa casse. */
class CompteRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        $nom = $this->input('name');

        $this->merge([
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
            'name' => is_string($nom) ? trim($nom) : $nom,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'bail', 'required', 'string', 'email', 'max:255',
                function (string $attribut, mixed $valeur, Closure $echec) {
                    if (DB::table('users')->whereRaw('lower(email) = ?', [$valeur])->exists()) {
                        $echec('Cette adresse email est déjà utilisée.');
                    }
                },
            ],
        ];
    }
}
