<?php

namespace App\Http\Responses;

use App\Audit\AuditResult;
use App\Dossier\CoffreDocuments;
use App\Dossier\DocumentAltere;
use App\Models\Document;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réponse de téléchargement d'un document : nom de fichier neutre (jamais le titre), type issu du
 * format vérifié au dépôt, pas d'interprétation par le navigateur ni de mise en cache. Un fichier
 * absent ou altéré n'est jamais servi : erreur 500 neutre, journalisée.
 */
final class TelechargementDocument
{
    public static function depuis(Document $document, CoffreDocuments $coffre): Response
    {
        try {
            $contenu = $coffre->lire($document);
        } catch (DocumentAltere) {
            audit()->record('document.integrity_failed', $document, AuditResult::Failed, [
                'patient_id' => $document->patient_id,
                'document_id' => $document->id,
            ]);
            abort(500);
        }

        $nom = "medlink-document-{$document->id}.{$document->format->extension()}";

        return new Response($contenu, 200, [
            'Content-Type' => $document->format->mime(),
            'Content-Disposition' => "attachment; filename=\"{$nom}\"",
            'Content-Length' => (string) strlen($contenu),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
