<?php

namespace App\Http\Controllers\Agenda;

use App\Agenda\AgendaPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agenda\AgendaRequest;
use App\RendezVous\ConflictDetector;
use Inertia\Inertia;
use Inertia\Response;

/** Agenda unifié du praticien connecté sur ses cliniques (PRA-02). */
class AgendaController extends Controller
{
    public function __invoke(AgendaRequest $request, AgendaPresenter $presenter, ConflictDetector $detector): Response
    {
        $fiche = $request->user()?->praticien;

        return Inertia::render('praticien/agenda', [
            'fiche' => $fiche !== null,
            'agenda' => $fiche === null ? null : $presenter->for($fiche, $request->vue(), $request->jour(), avecMotif: true),
            'conflits' => $fiche === null ? [] : $detector->bandeau($fiche),
        ]);
    }
}
