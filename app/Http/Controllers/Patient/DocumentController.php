<?php

namespace App\Http\Controllers\Patient;

use App\Audit\AuditResult;
use App\Dossier\CoffreDocuments;
use App\Http\Controllers\Controller;
use App\Http\Responses\TelechargementDocument;
use App\Models\Document;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * « Mes résultats » (PAT-08) : documents publiés et non retirés du dossier du patient connecté (RG-06,
 * RG-07). Un document d'un autre patient, non publié ou retiré n'existe pas pour lui : 404.
 */
class DocumentController extends Controller
{
    public function index(Request $request): Response
    {
        $patient = $request->user()?->patient;
        $timezone = (string) config('medlink.agenda.timezone');
        $documents = $patient === null ? collect() : Document::query()->publies()
            ->where('patient_id', $patient->id)
            ->with('praticien.user')
            ->orderByDesc('publie_le')
            ->orderByDesc('id')
            ->get();

        if ($patient !== null) {
            audit()->record('documents.listed', $patient, context: ['patient_id' => $patient->id]);
        }

        return Inertia::render('patient/documents/index', [
            'documents' => $documents->map(fn (Document $document) => [
                'id' => $document->id,
                'titre' => $document->titre,
                'type' => $document->type->value,
                'format' => $document->format->value,
                'date' => $document->publie_le?->setTimezone($timezone)->toIso8601String(),
                'praticien' => $document->praticien->user->name,
            ])->values(),
        ]);
    }

    public function download(Request $request, int $document, CoffreDocuments $coffre): HttpResponse
    {
        $patient = $request->user()->patient ?? abort(404);
        $trouve = Document::query()->publies()->where('patient_id', $patient->id)->find($document);

        // Document d'un autre dossier, non publié ou retiré : introuvable pour lui, mais la tentative est tracée (SEC-06).
        if ($trouve === null) {
            audit()->record('document.downloaded', null, AuditResult::Denied, [
                'patient_id' => $patient->id,
                'document_id' => $document,
                'role' => 'patient',
            ]);
            abort(404);
        }

        $reponse = TelechargementDocument::depuis($trouve, $coffre);
        audit()->record('document.downloaded', $trouve, context: [
            'patient_id' => $trouve->patient_id,
            'praticien_id' => $trouve->praticien_id,
            'document_id' => $trouve->id,
            'role' => 'patient',
        ]);

        return $reponse;
    }
}
