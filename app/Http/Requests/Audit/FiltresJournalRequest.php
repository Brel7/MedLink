<?php

namespace App\Http\Requests\Audit;

use App\Audit\AuditResult;
use App\Audit\LibellesActions;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtres du journal d'audit (DSI-02). Les dates sont des jours de Tunis ; la période ne dépasse pas un an.
 * Un numéro de dossier inconnu n'est pas une erreur : un filtre n'est pas une ressource, la liste est simplement vide.
 */
class FiltresJournalRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['nullable', 'string', 'max:255'],
            'dossier' => ['nullable', 'string', 'max:32'],
            'action' => ['nullable', 'string', Rule::in(LibellesActions::filtres())],
            'resultat' => ['nullable', 'string', Rule::in(array_column(AuditResult::cases(), 'value'))],
            'du' => ['nullable', 'string', 'date_format:Y-m-d'],
            'au' => [
                'nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:du',
                function (string $attribut, mixed $valeur, Closure $echec) {
                    $du = $this->input('du');
                    if (! is_string($du) || ! is_string($valeur)) {
                        return;
                    }

                    $debut = CarbonImmutable::createFromFormat('Y-m-d', $du);
                    $fin = CarbonImmutable::createFromFormat('Y-m-d', $valeur);
                    $maximum = (int) config('medlink.statistiques.periode_max_jours');

                    if ($debut instanceof CarbonImmutable && $fin instanceof CarbonImmutable && (int) $debut->diffInDays($fin) + 1 > $maximum) {
                        $echec('La période ne peut pas dépasser un an.');
                    }
                },
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'au.after_or_equal' => 'La date de fin doit être postérieure ou égale à la date de début.',
        ];
    }

    /**
     * Filtres renseignés, tels qu'ils sont appliqués et journalisés.
     *
     * @return array{email?: string, dossier?: string, action?: string, resultat?: string, du?: string, au?: string}
     */
    public function filtres(): array
    {
        /** @var array{email?: string|null, dossier?: string|null, action?: string|null, resultat?: string|null, du?: string|null, au?: string|null} $valide */
        $valide = $this->validated();

        return array_filter(
            $valide,
            fn (?string $valeur) => $valeur !== null && trim($valeur) !== '',
        );
    }
}
