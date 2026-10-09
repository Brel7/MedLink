<?php

namespace App\Http\Requests\Agenda;

use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Praticien;
use App\Models\Trajet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Plage de la semaine type (PRA-03). Le praticien concerné est toujours celui du compte connecté :
 * aucun identifiant de praticien n'est lu dans la requête.
 */
class DisponibiliteRequest extends FormRequest
{
    private const HEURE = '/^([01]\d|2[0-3]):[0-5]\d$/';

    public function authorize(): bool
    {
        $plage = $this->route('disponibilite');

        return $this->praticien() !== null
            && (! $plage instanceof Disponibilite || ($this->user()?->can('update', $plage) ?? false));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $cliniques = $this->praticien()?->cliniques()->where('active', true)->pluck('cliniques.id')->all() ?? [];

        return [
            'jour' => ['required', 'integer', 'between:1,7'],
            'clinique_id' => ['required', 'integer', Rule::in($cliniques)],
            'debut' => ['required', 'regex:'.self::HEURE],
            'fin' => ['required', 'regex:'.self::HEURE],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'clinique_id.in' => 'Choisissez une de vos cliniques actives.',
            'debut.regex' => 'Saisissez une heure au format HH:MM.',
            'fin.regex' => 'Saisissez une heure au format HH:MM.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->hasAny(['jour', 'clinique_id', 'debut', 'fin'])) {
                return;
            }

            [$debut, $fin] = [$this->minutes('debut'), $this->minutes('fin')];
            $duree = $this->praticien()?->specialite->duree_minutes ?? 0;

            match (true) {
                $debut % 5 !== 0 => $validator->errors()->add('debut', 'Les heures se saisissent par pas de 5 minutes.'),
                $fin % 5 !== 0 => $validator->errors()->add('fin', 'Les heures se saisissent par pas de 5 minutes.'),
                $debut < 420 => $validator->errors()->add('debut', 'Une plage commence au plus tôt à 07:00.'),
                $fin > 1260 => $validator->errors()->add('fin', 'Une plage se termine au plus tard à 21:00.'),
                $fin <= $debut => $validator->errors()->add('fin', 'La fin doit être après le début.'),
                $fin - $debut < $duree => $validator->errors()->add('fin', "La plage doit durer au moins une consultation ({$duree} min)."),
                default => $this->checkOverlap($validator, $debut, $fin),
            };
        }];
    }

    /** @return array{jour_semaine: int, clinique_id: int, debut_minutes: int, fin_minutes: int} */
    public function plage(): array
    {
        return [
            'jour_semaine' => (int) $this->validated('jour'),
            'clinique_id' => (int) $this->validated('clinique_id'),
            'debut_minutes' => $this->minutes('debut'),
            'fin_minutes' => $this->minutes('fin'),
        ];
    }

    public function praticien(): ?Praticien
    {
        return $this->user()?->praticien;
    }

    private function minutes(string $field): int
    {
        [$heures, $minutes] = array_map(intval(...), explode(':', (string) $this->input($field)));

        return $heures * 60 + $minutes;
    }

    private function checkOverlap(Validator $validator, int $debut, int $fin): void
    {
        $plage = $this->route('disponibilite');
        $exclue = $plage instanceof Disponibilite ? $plage->id : null;

        $conflit = Disponibilite::query()
            ->where('praticien_id', $this->praticien()?->id)
            ->where('jour_semaine', (int) $this->input('jour'))
            ->where('debut_minutes', '<', $fin)
            ->where('fin_minutes', '>', $debut)
            ->when($exclue !== null, fn ($query) => $query->whereKeyNot($exclue))
            ->with('clinique')
            ->first();

        if ($conflit !== null) {
            $validator->errors()->add('debut', sprintf(
                'Chevauche votre plage du %s %s–%s à %s.',
                Disponibilite::JOURS[$conflit->jour_semaine],
                $conflit->debut(),
                $conflit->fin(),
                $conflit->clinique->nom,
            ));

            return;
        }

        $this->checkTravel($validator, $debut, $fin, $exclue);
    }

    /** Le même jour, une plage dans une autre clinique laisse le temps de s'y rendre (spec §9). */
    private function checkTravel(Validator $validator, int $debut, int $fin, ?int $exclue): void
    {
        $clinique = (int) $this->input('clinique_id');
        $nouvelle = Clinique::find($clinique);

        $autres = Disponibilite::query()
            ->where('praticien_id', $this->praticien()?->id)
            ->where('jour_semaine', (int) $this->input('jour'))
            ->where('clinique_id', '<>', $clinique)
            ->when($exclue !== null, fn ($query) => $query->whereKeyNot($exclue))
            ->with('clinique')
            ->orderBy('debut_minutes')
            ->get();

        foreach ($autres as $autre) {
            $trajet = Trajet::minutesEntre($autre->clinique_id, $clinique);
            $avant = $autre->fin_minutes <= $debut;
            $ecart = $avant ? $debut - $autre->fin_minutes : $autre->debut_minutes - $fin;

            if ($ecart < $trajet) {
                $validator->errors()->add('debut', sprintf(
                    'Prévoyez %s de trajet entre %s et %s : votre plage de %s %s à %s.',
                    Trajet::libelle($trajet),
                    $autre->clinique->nom,
                    $nouvelle?->nom,
                    $autre->clinique->nom,
                    $avant ? 'se termine' : 'commence',
                    $avant ? $autre->fin() : $autre->debut(),
                ));

                return;
            }
        }
    }
}
