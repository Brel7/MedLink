<?php

namespace App\Http\Requests\Alertes;

use App\Models\RegleAlerte;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Réglage d'une règle d'alerte (DSI-03) : seuil de 1 à 1000, fenêtre de 1 à 1440 minutes, activation.
 * La règle de connexion inhabituelle n'a ni seuil ni fenêtre réglables : on ne peut que l'activer ou la désactiver.
 */
class RegleAlerteRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $regle = $this->route('regle');
        $reglable = $regle instanceof RegleAlerte && $regle->seuil !== null;

        return [
            'active' => ['required', 'boolean'],
            'seuil' => $reglable ? ['required', 'integer', 'min:1', 'max:1000'] : ['prohibited'],
            'fenetre_minutes' => $reglable ? ['required', 'integer', 'min:1', 'max:1440'] : ['prohibited'],
        ];
    }

    /**
     * Valeurs à appliquer, typées ; seuil et fenêtre ne sont présents que pour une règle à seuil.
     *
     * @return array{active: bool, seuil?: int, fenetre_minutes?: int}
     */
    public function reglage(): array
    {
        $reglage = ['active' => $this->boolean('active')];

        if ($this->has('seuil')) {
            $reglage['seuil'] = $this->integer('seuil');
            $reglage['fenetre_minutes'] = $this->integer('fenetre_minutes');
        }

        return $reglage;
    }
}
