<?php

namespace App\Dossier;

use App\Audit\AuditResult;
use App\Enums\TypeDocument;
use App\Models\Document;
use App\Models\Patient;
use App\Models\Praticien;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Dépôt d'un document (PRA-06) dans un ordre strict : taille, vrai format (R4), antivirus (R5),
 * puis seulement coffre chiffré et base. Rien n'est écrit sur disque avant la fin de l'analyse ;
 * le titre n'apparaît jamais dans le journal (R6).
 */
class DepotDocument
{
    public const MESSAGE_FORMAT = 'Formats acceptés : PDF, JPEG ou PNG, 10 Mo au plus.';

    public const MESSAGE_VIRUS = 'Ce fichier a été bloqué par l’analyse antivirus.';

    public const MESSAGE_INDISPONIBLE = 'L’analyse antivirus est indisponible, réessayez dans quelques minutes.';

    public function __construct(private readonly Antivirus $antivirus, private readonly CoffreDocuments $coffre) {}

    public function deposer(Patient $patient, Praticien $auteur, string $titre, TypeDocument $type, UploadedFile $fichier): Document
    {
        $contexte = ['patient_id' => $patient->id, 'praticien_id' => $auteur->id];
        $tailleMax = (int) config('medlink.dossier.taille_max_ko') * 1024;

        $taille = (int) $fichier->getSize();
        if ($taille > $tailleMax) {
            $this->refuser($patient, $contexte + ['motif_refus' => 'taille'], self::MESSAGE_FORMAT);
        }
        $contenu = $taille > 0 ? (string) $fichier->get() : '';
        if ($contenu === '' || strlen($contenu) > $tailleMax) {
            $this->refuser($patient, $contexte + ['motif_refus' => $contenu === '' ? 'vide' : 'taille'], self::MESSAGE_FORMAT);
        }

        $format = SignatureFichier::detecter($contenu);
        if ($format === null) {
            $this->refuser($patient, $contexte + ['motif_refus' => 'format'], self::MESSAGE_FORMAT);
        }

        try {
            $signature = $this->antivirus->analyser($contenu);
        } catch (AntivirusIndisponible) {
            $this->refuser($patient, $contexte + ['motif_refus' => 'antivirus_indisponible'], self::MESSAGE_INDISPONIBLE);
        }
        if ($signature !== null) {
            audit()->record('document.virus_detected', $patient, AuditResult::Denied, $contexte + ['signature' => $signature]);
            throw ValidationException::withMessages(['fichier' => self::MESSAGE_VIRUS]);
        }

        $chemin = $this->coffre->ecrire($contenu);
        try {
            $document = Document::create([
                'patient_id' => $patient->id,
                'praticien_id' => $auteur->id,
                'type' => $type,
                'titre' => $titre,
                'format' => $format,
                'taille' => strlen($contenu),
                'empreinte' => hash('sha256', $contenu),
                'chemin' => $chemin,
            ]);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($chemin);
            throw $e;
        }

        audit()->record('document.uploaded', $document, context: $contexte + [
            'type' => $type->value, 'format' => $format->value, 'taille' => $document->taille,
        ]);

        return $document;
    }

    /**
     * @param  array<string, mixed>  $contexte
     */
    private function refuser(Patient $patient, array $contexte, string $message): never
    {
        audit()->record('document.rejected', $patient, AuditResult::Denied, $contexte);

        throw ValidationException::withMessages(['fichier' => $message]);
    }
}
