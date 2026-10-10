<?php

namespace App\Http\Requests\Dossier;

use App\Models\CompteRendu;
use App\Models\Patient;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Contenu d'un compte-rendu (PRA-05). Le rendez-vous lié, facultatif, doit être un rendez-vous de ce
 * patient avec le praticien connecté : un identifiant forgé est une erreur de validation.
 */
class CompteRenduRequest extends FormRequest
{
    /** Droits vérifiés avant la validation : un corps forgé sur un dossier d'autrui donne un 403 journalisé. */
    public function authorize(): bool
    {
        $compteRendu = $this->route('compteRendu');
        $patient = $this->route('patient');

        return $compteRendu instanceof CompteRendu
            ? (bool) $this->user()?->can('update', $compteRendu)
            : $patient instanceof Patient && (bool) $this->user()?->can('ouvrirDossier', $patient);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $patient = $this->route('patient');

        return [
            'contenu' => ['required', 'string', 'max:'.(int) config('medlink.dossier.contenu_max')],
            'rendez_vous_id' => [
                'nullable', 'integer',
                Rule::exists('rendez_vous', 'id')->where(fn (Builder $query) => $query
                    ->where('patient_id', $patient instanceof Patient ? $patient->id : 0)
                    ->where('praticien_id', $this->user()?->praticien->id ?? 0)),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'contenu.required' => 'Le compte-rendu ne peut pas être vide.',
            'contenu.max' => 'Le compte-rendu dépasse la longueur autorisée.',
            'rendez_vous_id.exists' => 'Ce rendez-vous ne fait pas partie de vos consultations avec ce patient.',
        ];
    }
}
