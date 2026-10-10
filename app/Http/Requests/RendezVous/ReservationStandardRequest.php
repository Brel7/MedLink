<?php

namespace App\Http\Requests\RendezVous;

use App\Models\Praticien;

/**
 * Réservation par le standard (ADM-07) pour le dossier de l'adresse. Pas de champ motif : s'il est
 * envoyé, il n'est pas lu.
 */
class ReservationStandardRequest extends DeplacementRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'praticien_id' => ['required', 'integer', 'exists:praticiens,id'],
        ];
    }

    public function praticien(): Praticien
    {
        return Praticien::query()->findOrFail((int) $this->validated('praticien_id'));
    }
}
