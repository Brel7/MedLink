<?php

namespace App\Http\Controllers\Dsi;

use App\Audit\AuditResult;
use App\Audit\ConsultationJournal;
use App\Audit\LibellesActions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\FiltresJournalRequest;
use App\Models\AuditLog;
use Inertia\Inertia;
use Inertia\Response;

/** Journal d'audit (DSI-02) : consultation filtrée en lecture seule ; chaque consultation est elle-même journalisée (R8). */
class JournalController extends Controller
{
    public function index(FiltresJournalRequest $request, ConsultationJournal $journal): Response
    {
        $filtres = $request->filtres();
        $entrees = $journal->rechercher($filtres);

        audit()->record('audit.viewed', null, context: [
            'filtres' => $filtres,
            'page' => $entrees->currentPage(),
            'resultats' => $entrees->total(),
        ]);

        return Inertia::render('dsi/journal/index', [
            'entrees' => $entrees->through(fn (AuditLog $ligne) => [
                'id' => $ligne->id,
                'quand' => $ligne->created_at->toIso8601String(),
                'email' => $ligne->user?->email,
                'action' => $ligne->action,
                'libelle' => LibellesActions::libelle($ligne->action),
                'resultat' => $ligne->result->value,
                'ip' => $ligne->ip,
                'sujet' => $ligne->subject_type !== null ? class_basename($ligne->subject_type).' #'.$ligne->subject_id : null,
                'contexte' => $ligne->context,
            ]),
            'filtres' => [
                'email' => $filtres['email'] ?? '',
                'dossier' => $filtres['dossier'] ?? '',
                'action' => $filtres['action'] ?? '',
                'resultat' => $filtres['resultat'] ?? '',
                'du' => $filtres['du'] ?? '',
                'au' => $filtres['au'] ?? '',
            ],
            'domaines' => LibellesActions::options(),
            'resultats' => array_map(fn (AuditResult $r) => ['value' => $r->value, 'label' => match ($r) {
                AuditResult::Success => 'Réussi',
                AuditResult::Denied => 'Refusé',
                AuditResult::Failed => 'Échec',
            }], AuditResult::cases()),
        ]);
    }
}
