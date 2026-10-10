<?php

namespace App\Dossier;

use App\Enums\StatutRendezVous;
use App\Models\Patient;
use App\Models\Praticien;
use Illuminate\Database\Eloquent\Builder;

/**
 * Relation thérapeutique (CDC §4.3, PRA-04) : au moins un rendez-vous confirmé, passé ou à venir, ou
 * non honoré, entre le patient et le praticien. Un rendez-vous annulé ne l'ouvre pas : réserver puis
 * annuler aussitôt ne doit pas donner accès à un dossier.
 */
class RelationTherapeutique
{
    private const STATUTS = [StatutRendezVous::Confirme, StatutRendezVous::NonHonore];

    public function existe(Praticien $praticien, Patient $patient): bool
    {
        return $patient->rendezVous()
            ->where('praticien_id', $praticien->id)
            ->whereIn('statut', $this->statuts())
            ->exists();
    }

    /** @return Builder<Patient> */
    public function patientsDe(Praticien $praticien): Builder
    {
        return Patient::query()->whereHas('rendezVous', fn (Builder $rdv) => $rdv
            ->where('praticien_id', $praticien->id)
            ->whereIn('statut', $this->statuts()));
    }

    /** @return list<string> */
    private function statuts(): array
    {
        return array_map(fn (StatutRendezVous $statut) => $statut->value, self::STATUTS);
    }
}
