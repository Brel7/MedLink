<?php

namespace App\Http\Requests\Agenda;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Période d'agenda demandée dans l'URL. Une période hors de la fenêtre autorisée, ou un paramètre
 * illisible, est refusée (422) : l'agenda ne peut pas servir à lancer des calculs démesurés.
 */
class AgendaRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'vue' => ['nullable', 'string', 'in:semaine,jour'],
            'date' => ['nullable', 'string', 'date_format:Y-m-d'],
        ];
    }

    protected function failedValidation(Validator $validator): never
    {
        abort(422);
    }

    protected function passedValidation(): void
    {
        $date = $this->jour();
        [$min, $max] = self::bounds();

        abort_if($date->lessThan($min) || $date->greaterThan($max), 422);
    }

    public function vue(): string
    {
        return (string) ($this->validated('vue') ?? 'semaine');
    }

    public function jour(): CarbonImmutable
    {
        $timezone = (string) config('medlink.agenda.timezone');
        $date = $this->input('date');

        return is_string($date)
            ? CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone) ?? CarbonImmutable::today($timezone)
            : CarbonImmutable::today($timezone);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} Première et dernière date consultables. */
    public static function bounds(): array
    {
        $today = CarbonImmutable::today((string) config('medlink.agenda.timezone'));

        return [
            $today->subDays((int) config('medlink.agenda.past_days')),
            $today->addDays((int) config('medlink.agenda.future_days')),
        ];
    }
}
