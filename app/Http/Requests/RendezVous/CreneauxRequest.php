<?php

namespace App\Http\Requests\RendezVous;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Recherche de créneaux libres (PAT-04) : une semaine à partir d'une date comprise entre aujourd'hui
 * et l'horizon de réservation. Un paramètre illisible ou hors fenêtre est refusé (422).
 */
class CreneauxRequest extends FormRequest
{
    public const JOURS = 7;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'specialite' => ['nullable', 'integer'],
            'clinique' => ['nullable', 'integer'],
            'praticien' => ['nullable', 'integer'],
            'date' => ['nullable', 'string', 'date_format:Y-m-d'],
            'remplace' => ['nullable', 'integer'],
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        abort(422);
    }

    protected function passedValidation(): void
    {
        [$min, $max] = self::bounds();
        $date = $this->jour();

        abort_if($date->lessThan($min) || $date->greaterThan($max), 422);
    }

    public function jour(): CarbonImmutable
    {
        $timezone = (string) config('medlink.agenda.timezone');
        $date = $this->input('date');

        return is_string($date)
            ? CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone) ?? CarbonImmutable::today($timezone)
            : CarbonImmutable::today($timezone);
    }

    public function filtre(string $cle): ?int
    {
        $valeur = $this->validated($cle);

        return $valeur === null ? null : (int) $valeur;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} Première et dernière date de recherche. */
    public static function bounds(): array
    {
        $today = CarbonImmutable::today((string) config('medlink.agenda.timezone'));

        return [$today, $today->addWeeks((int) config('medlink.agenda.horizon_weeks'))];
    }
}
