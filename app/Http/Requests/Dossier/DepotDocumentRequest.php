<?php

namespace App\Http\Requests\Dossier;

use App\Dossier\DepotDocument;
use App\Enums\TypeDocument;
use App\Models\Patient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Dépôt d'un document (PRA-06) : titre, type et fichier. Le contrôle du fichier lui-même (taille,
 * vrai format, antivirus) est fait par DepotDocument ; ici, seulement la forme de la requête.
 */
class DepotDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $patient = $this->route('patient');

        return $patient instanceof Patient && (bool) $this->user()?->can('ouvrirDossier', $patient);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'titre' => ['required', 'string', 'max:'.(int) config('medlink.dossier.titre_max')],
            'type' => ['required', 'string', Rule::enum(TypeDocument::class)],
            'fichier' => ['required', 'file'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'titre.required' => 'Donnez un titre au document.',
            'titre.string' => 'Le titre doit être un texte.',
            'titre.max' => 'Le titre ne doit pas dépasser '.(int) config('medlink.dossier.titre_max').' caractères.',
            'type.*' => 'Choisissez « Résultat d’examen » ou « Document ».',
            'fichier.required' => 'Choisissez un fichier.',
            'fichier.file' => DepotDocument::MESSAGE_FORMAT,
        ];
    }
}
