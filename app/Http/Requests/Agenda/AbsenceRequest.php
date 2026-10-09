<?php

namespace App\Http\Requests\Agenda;

use App\Models\Absence;
use App\Models\Praticien;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Absence du praticien connecté, sur une clinique ou sur toutes. Aucun motif n'est demandé ni
 * conservé (minimisation des données). Les heures saisies sont celles de Tunis.
 */
class AbsenceRequest extends FormRequest
{
    private const FORMAT = 'Y-m-d\TH:i';

    public function authorize(): bool
    {
        return $this->praticien() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['clinique_id' => $this->filled('clinique_id') ? $this->input('clinique_id') : null]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $cliniques = $this->praticien()?->cliniques()->pluck('cliniques.id')->all() ?? [];

        return [
            'debut' => ['required', 'date_format:'.self::FORMAT],
            'fin' => ['required', 'date_format:'.self::FORMAT],
            'clinique_id' => ['nullable', 'integer', Rule::in($cliniques)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'debut.date_format' => 'Saisissez une date et une heure valides.',
            'fin.date_format' => 'Saisissez une date et une heure valides.',
            'clinique_id.in' => 'Choisissez une de vos cliniques, ou toutes.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['debut', 'fin', 'clinique_id'])) {
                return;
            }

            [$debut, $fin] = [$this->moment('debut'), $this->moment('fin')];

            match (true) {
                $debut->lessThan(CarbonImmutable::now()) => $validator->errors()->add('debut', 'Une absence ne peut pas commencer dans le passé.'),
                $fin->lessThanOrEqualTo($debut) => $validator->errors()->add('fin', 'La fin doit être après le début.'),
                $debut->addYear()->lessThan($fin) => $validator->errors()->add('fin', 'Une absence dure au plus un an.'),
                default => $this->checkOverlap($validator, $debut, $fin),
            };
        }];
    }

    /** @return array{debut: CarbonImmutable, fin: CarbonImmutable, clinique_id: int|null} */
    public function absence(): array
    {
        $clinique = $this->validated('clinique_id');

        return [
            'debut' => $this->moment('debut'),
            'fin' => $this->moment('fin'),
            'clinique_id' => $clinique === null ? null : (int) $clinique,
        ];
    }

    public function praticien(): ?Praticien
    {
        return $this->user()?->praticien;
    }

    private function moment(string $field): CarbonImmutable
    {
        $moment = CarbonImmutable::createFromFormat(self::FORMAT, (string) $this->input($field), (string) config('medlink.agenda.timezone'));

        return $moment === null ? CarbonImmutable::now() : $moment->startOfMinute();
    }

    private function checkOverlap(Validator $validator, CarbonImmutable $debut, CarbonImmutable $fin): void
    {
        $conflit = Absence::query()
            ->where('praticien_id', $this->praticien()?->id)
            ->where('debut', '<', $fin->utc())
            ->where('fin', '>', $debut->utc())
            ->first();

        if ($conflit !== null) {
            $timezone = (string) config('medlink.agenda.timezone');
            $validator->errors()->add('debut', sprintf(
                'Chevauche votre absence du %s au %s.',
                $conflit->debut->setTimezone($timezone)->format('d/m/Y H:i'),
                $conflit->fin->setTimezone($timezone)->format('d/m/Y H:i'),
            ));
        }
    }
}
