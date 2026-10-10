<?php

namespace App\Http\Controllers\Administratif;

use App\Http\Controllers\Controller;
use App\Http\Requests\Statistiques\PeriodeRequest;
use App\Models\Clinique;
use App\Statistiques\IndicateursActivite;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Supervision de l'activité (ADM-05) : indicateurs agrégés par clinique et par période, sans aucun nom,
 * motif ni contenu médical. Chaque consultation est journalisée avec ses filtres.
 */
class SupervisionController extends Controller
{
    public function __construct(private readonly IndicateursActivite $indicateurs) {}

    public function index(PeriodeRequest $request): Response
    {
        $periode = $request->periode();
        $clinique = $request->clinique();

        audit()->record('stats.viewed', context: [
            'du' => $periode->du->toDateString(),
            'au' => $periode->au->toDateString(),
            'clinique_id' => $clinique?->id,
        ]);

        return Inertia::render('administratif/supervision/index', [
            'filtres' => [
                'du' => $periode->du->toDateString(),
                'au' => $periode->au->toDateString(),
                'clinique' => $clinique?->id,
            ],
            'cliniques' => Clinique::query()->orderBy('nom')->get(['id', 'nom'])
                ->map(fn (Clinique $c) => ['id' => $c->id, 'nom' => $c->nom])->values(),
            'indicateurs' => $this->indicateurs->calculer($periode, $clinique),
        ]);
    }
}
