<?php

namespace App\Http\Controllers\Dsi;

use App\Exploitation\ControlesSysteme;
use App\Http\Controllers\Controller;
use App\Models\ControleSysteme;
use App\Models\Sauvegarde;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/** État du système (SEC-09, R14 et R15) : dernier résultat de chaque contrôle et suivi des sauvegardes. */
class EtatSystemeController extends Controller
{
    public function index(): Response
    {
        $ordre = array_keys(ControlesSysteme::LIBELLES);
        $controles = ControleSysteme::all()
            ->sortBy(fn (ControleSysteme $controle) => array_search($controle->code, $ordre, true))
            ->values()
            ->map(fn (ControleSysteme $controle) => [
                'code' => $controle->code,
                'libelle' => ControlesSysteme::LIBELLES[$controle->code] ?? $controle->code,
                'statut' => $controle->statut,
                'message' => $controle->message,
                'depuis' => $this->tunis($controle->depuis),
                'verifie_le' => $this->tunis($controle->verifie_le),
            ]);

        $derniere = Sauvegarde::where('statut', Sauvegarde::REUSSIE)->latest('debut')->first();
        $restauration = Sauvegarde::whereNotNull('restauration_testee_le')->latest('restauration_testee_le')->first();
        $dernierControle = ControleSysteme::max('verifie_le');

        return Inertia::render('dsi/etat-systeme/index', [
            'controles' => $controles,
            'sauvegarde' => $derniere === null ? null : [
                'fichier' => $derniere->fichier,
                'taille' => $derniere->taille,
                'fin' => $this->tunis($derniere->fin),
                'copie_distante_verifiee_le' => $this->tunis($derniere->copie_distante_verifiee_le),
            ],
            'restauration' => $restauration === null ? null : [
                'testee_le' => $this->tunis($restauration->restauration_testee_le),
                'duree_s' => $restauration->duree_restauration_s,
            ],
            // Les contrôles tournent sur le planificateur : s'il s'arrête, l'écran le dit au lieu d'afficher un état figé.
            'planificateurArrete' => $dernierControle !== null
                && CarbonImmutable::parse($dernierControle)->lt(now()->subMinutes(2 * (int) config('medlink.supervision.planificateur_minutes'))),
        ]);
    }

    private function tunis(?CarbonImmutable $instant): ?string
    {
        return $instant?->setTimezone((string) config('medlink.agenda.timezone'))->toIso8601String();
    }
}
