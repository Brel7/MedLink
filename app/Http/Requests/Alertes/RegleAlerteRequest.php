<?php

namespace App\Http\Requests\Alertes;

use App\Models\RegleAlerte;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Réglage d'une règle d'alerte (DSI-03) : activation pour toutes ; seuil de 1 à 1000 et fenêtre de 1 à 1440 minutes
 * pour les règles à seuil ; pour la connexion inhabituelle, plage horaire (`H:i`, heure de Tunis, une fin avant le
 * début traverse minuit) et jours d'historique des adresses IP (1 à 365). Un champ d'une autre règle est refusé.
 */
class RegleAlerteRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $regle = $this->route('regle');
        $aSeuil = $regle instanceof RegleAlerte && $regle->seuil !== null;
        $connexion = $regle instanceof RegleAlerte && $regle->code === RegleAlerte::CONNEXION_INHABITUELLE;

        return [
            'active' => ['required', 'boolean'],
            'seuil' => $aSeuil ? ['required', 'integer', 'min:1', 'max:1000'] : ['prohibited'],
            'fenetre_minutes' => $aSeuil ? ['required', 'integer', 'min:1', 'max:1440'] : ['prohibited'],
            'debut' => $connexion ? ['required', 'string', 'date_format:H:i'] : ['prohibited'],
            'fin' => $connexion ? ['required', 'string', 'date_format:H:i'] : ['prohibited'],
            'historique_jours' => $connexion ? ['required', 'integer', 'min:1', 'max:365'] : ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'debut.date_format' => 'L’heure de début doit être au format HH:MM.',
            'fin.date_format' => 'L’heure de fin doit être au format HH:MM.',
            'historique_jours.min' => 'L’historique va de 1 à 365 jours.',
            'historique_jours.max' => 'L’historique va de 1 à 365 jours.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'debut' => 'heure de début',
            'fin' => 'heure de fin',
            'historique_jours' => 'historique',
        ];
    }

    /**
     * Valeurs à appliquer, typées ; seuil et fenêtre ne sont présents que pour une règle à seuil,
     * la plage et l'historique que pour la connexion inhabituelle.
     *
     * @return array{active: bool, seuil?: int, fenetre_minutes?: int, parametres?: array{debut: string, fin: string, historique_jours: int}}
     */
    public function reglage(): array
    {
        $reglage = ['active' => $this->boolean('active')];

        if ($this->has('seuil')) {
            $reglage['seuil'] = $this->integer('seuil');
            $reglage['fenetre_minutes'] = $this->integer('fenetre_minutes');
        }

        if ($this->has('debut')) {
            $reglage['parametres'] = [
                'debut' => $this->string('debut')->toString(),
                'fin' => $this->string('fin')->toString(),
                'historique_jours' => $this->integer('historique_jours'),
            ];
        }

        return $reglage;
    }
}
