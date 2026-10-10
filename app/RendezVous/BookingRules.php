<?php

namespace App\RendezVous;

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\RendezVous;
use Carbon\CarbonImmutable;

/** Règles de gestion des rendez-vous (CDC §5.1), lues dans `config('medlink.rendez_vous')`. */
final class BookingRules
{
    /** Réservation en ligne au plus tard `delai_minimum_minutes` avant le début. */
    public function delaiMinimumRespecte(CarbonImmutable $debut, CarbonImmutable $now): bool
    {
        return $debut->greaterThanOrEqualTo($now->addMinutes((int) config('medlink.rendez_vous.delai_minimum_minutes')));
    }

    /**
     * RG-02 : le patient annule ou reporte jusqu'à `annulation_heures` avant (égalité incluse) ; au-delà,
     * il appelle la clinique. Praticien et administratif agissent sur tout rendez-vous futur.
     */
    public function modifiablePar(RendezVous $rdv, Role $role, CarbonImmutable $now): bool
    {
        if ($rdv->statut !== StatutRendezVous::Confirme || ! $rdv->debut->greaterThan($now)) {
            return false;
        }

        return match ($role) {
            Role::Patient => $rdv->debut->greaterThanOrEqualTo($now->addHours((int) config('medlink.rendez_vous.annulation_heures'))),
            Role::Praticien, Role::Administratif => true,
            Role::Dsi => false,
        };
    }

    /** RG-03 : nombre maximal de rendez-vous futurs confirmés par dossier. */
    public function limiteAtteinte(int $futursConfirmes): bool
    {
        return $futursConfirmes >= (int) config('medlink.rendez_vous.max_futurs');
    }
}
