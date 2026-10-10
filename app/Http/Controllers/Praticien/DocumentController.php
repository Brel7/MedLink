<?php

namespace App\Http\Controllers\Praticien;

use App\Dossier\CoffreDocuments;
use App\Dossier\DepotDocument;
use App\Enums\TypeDocument;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dossier\DepotDocumentRequest;
use App\Http\Responses\TelechargementDocument;
use App\Models\Document;
use App\Models\Patient;
use App\Notifications\Dossier\DocumentDisponible;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Documents du dossier (PRA-06) : dépôt contrôlé, publication au patient, retrait, téléchargement. */
class DocumentController extends Controller
{
    public function store(DepotDocumentRequest $request, Patient $patient, DepotDocument $depot): RedirectResponse
    {
        $depot->deposer(
            $patient,
            $request->user()->praticien ?? abort(403),
            $request->string('titre')->toString(),
            TypeDocument::from($request->string('type')->toString()),
            $request->file('fichier') ?? abort(422),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Document déposé. Le patient ne le voit pas tant que vous ne l’avez pas publié.']);

        return to_route('praticien.patients.show', $patient);
    }

    public function publish(Document $document): RedirectResponse
    {
        Gate::authorize('publish', $document);

        // Publication conditionnelle : deux clics simultanés ne publient (et ne notifient) qu'une fois.
        $publie = Document::query()->whereKey($document->id)->whereNull('publie_le')->update(['publie_le' => now()->utc()]);
        abort_if($publie === 0, 403);

        audit()->record('document.published', $document, context: $this->contexte($document));
        $compte = $document->patient->user;
        if ($compte !== null && $compte->status === UserStatus::Active) {
            $compte->notify(new DocumentDisponible($document));
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Document publié : le patient peut le consulter.']);

        return to_route('praticien.patients.show', $document->patient_id);
    }

    public function withdraw(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('withdraw', $document);

        $retire = Document::query()->whereKey($document->id)->whereNotNull('publie_le')->whereNull('retire_le')
            ->update(['retire_le' => now()->utc(), 'retire_par_user_id' => $request->user()?->id]);
        abort_if($retire === 0, 403);

        audit()->record('document.withdrawn', $document, context: [
            ...$this->contexte($document),
            'retire_par_auteur' => $document->praticien_id === $request->user()?->praticien?->id,
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Document retiré : le patient ne le voit plus.']);

        return to_route('praticien.patients.show', $document->patient_id);
    }

    public function download(Document $document, CoffreDocuments $coffre): Response
    {
        Gate::authorize('view', $document);

        $reponse = TelechargementDocument::depuis($document, $coffre);
        audit()->record('document.downloaded', $document, context: $this->contexte($document) + ['role' => 'praticien']);

        return $reponse;
    }

    /** @return array<string, int> Identifiants seulement : jamais le titre (R6). */
    private function contexte(Document $document): array
    {
        return [
            'patient_id' => $document->patient_id,
            'praticien_id' => $document->praticien_id,
            'document_id' => $document->id,
        ];
    }
}
