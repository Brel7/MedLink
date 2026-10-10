<?php

namespace App\Http\Requests\Statistiques;

use App\Models\Clinique;
use App\Statistiques\Periode;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtres du tableau de bord et de l'export (ADM-05, ADM-06) : clinique, période en dates de Tunis
 * (fin non antérieure au début, au plus `periode_max_jours`) et, pour l'export, le grain. Une saisie
 * illisible, inexistante (30 février) ou hors limites est refusée (422), jamais corrigée en silence.
 */
class PeriodeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'du' => ['nullable', 'string', 'date_format:Y-m-d'],
            'au' => ['nullable', 'string', 'date_format:Y-m-d'],
            'clinique' => ['nullable', 'integer', 'min:1', 'exists:cliniques,id'],
            'grain' => ['nullable', 'string', 'in:semaine,mois'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $periode = Periode::depuis($validator->validated());

            if ($periode->jours() < 1) {
                $validator->errors()->add('au', 'La fin de la période précède son début.');
            } elseif ($periode->jours() > (int) config('medlink.statistiques.periode_max_jours')) {
                $validator->errors()->add('du', 'La période est trop longue.');
            }
        }];
    }

    protected function failedValidation(Validator $validator): never
    {
        abort(422);
    }

    public function periode(): Periode
    {
        return Periode::depuis($this->validated());
    }

    public function clinique(): ?Clinique
    {
        $id = $this->validated('clinique');

        return $id === null ? null : Clinique::query()->find((int) $id);
    }

    /** @return 'semaine'|'mois' */
    public function grain(): string
    {
        return $this->validated('grain') === 'mois' ? 'mois' : 'semaine';
    }
}
