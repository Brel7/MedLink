<?php

namespace App\Dossier;

use App\Enums\StatutRendezVous;
use App\Models\CompteRendu;
use App\Models\Document;
use App\Models\Patient;
use App\Models\Praticien;
use App\Models\RendezVous;
use Illuminate\Support\Str;

/**
 * Dossier vu par un praticien en relation avec le patient (PRA-04) : identité, ses rendez-vous avec
 * ce patient, comptes-rendus de tous les praticiens (dernière version) et documents.
 */
class DossierPresenter
{
    /** @return array<string, mixed> */
    public function pour(Patient $patient, Praticien $lecteur): array
    {
        $timezone = (string) config('medlink.agenda.timezone');

        return [
            'patient' => [
                'id' => $patient->id,
                'nom' => "{$patient->first_name} {$patient->last_name}",
                'dossier' => $patient->record_number,
                'naissance' => $patient->birth_date,
            ],
            'rendezVous' => $patient->rendezVous()
                ->where('praticien_id', $lecteur->id)
                ->with('clinique')
                ->orderByDesc('debut')
                ->get()
                ->map(fn (RendezVous $rdv) => [
                    'id' => $rdv->id,
                    'debut' => $rdv->debut->setTimezone($timezone)->toIso8601String(),
                    'clinique' => $rdv->clinique->nom,
                    'statut' => $rdv->statut->value,
                ])
                ->values(),
            'comptesRendus' => $patient->comptesRendus()
                ->with(['derniereVersion', 'praticien.user'])
                ->latest('updated_at')
                ->get()
                ->map(fn (CompteRendu $compteRendu) => [
                    'id' => $compteRendu->id,
                    'auteur' => $compteRendu->praticien->user->name,
                    'date' => $compteRendu->derniereVersion->created_at->setTimezone($timezone)->toIso8601String(),
                    'version' => $compteRendu->derniereVersion->numero,
                    'extrait' => Str::limit($compteRendu->derniereVersion->contenu, 200),
                    'modifiable' => $compteRendu->praticien_id === $lecteur->id,
                ])
                ->values(),
            'documents' => $patient->documents()
                ->with('praticien.user')
                ->latest()
                ->get()
                ->map(fn (Document $document) => [
                    'id' => $document->id,
                    'titre' => $document->titre,
                    'type' => $document->type->value,
                    'format' => $document->format->value,
                    'etat' => $document->retire_le !== null ? 'retire' : ($document->publie_le !== null ? 'publie' : 'depose'),
                    'date' => $document->created_at?->setTimezone($timezone)->toIso8601String(),
                    'auteur' => $document->praticien->user->name,
                    'actions' => $document->praticien_id === $lecteur->id,
                    // Le lecteur est en relation avec le patient : il peut retirer tout document publié (R16).
                    'retirable' => $document->estPublie(),
                ])
                ->values(),
        ];
    }

    /** @return array{dernier: string|null, prochain: string|null} Rendez-vous non annulés du patient avec ce praticien. */
    public function reperes(Patient $patient, Praticien $praticien): array
    {
        $timezone = (string) config('medlink.agenda.timezone');
        $rdv = $patient->rendezVous()
            ->where('praticien_id', $praticien->id)
            ->where('statut', '!=', StatutRendezVous::Annule->value);

        $dernier = (clone $rdv)->where('debut', '<=', now()->utc())->max('debut');
        $prochain = (clone $rdv)->where('debut', '>', now()->utc())->min('debut');
        $iso = fn (mixed $valeur) => $valeur === null ? null : now()->parse((string) $valeur)->setTimezone($timezone)->toIso8601String();

        return ['dernier' => $iso($dernier), 'prochain' => $iso($prochain)];
    }
}
