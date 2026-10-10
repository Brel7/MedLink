<?php

namespace Database\Factories;

use App\Enums\FormatDocument;
use App\Enums\TypeDocument;
use App\Models\Document;
use App\Models\Patient;
use App\Models\Praticien;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Ligne de document déposé, non publié ; le fichier chiffré n'est pas créé ici (voir CoffreDocuments).
 *
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    protected $model = Document::class;

    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'praticien_id' => Praticien::factory(),
            'type' => TypeDocument::Resultat,
            'titre' => 'Bilan sanguin',
            'format' => FormatDocument::Pdf,
            'taille' => 1024,
            'empreinte' => hash('sha256', 'contenu'),
            'chemin' => 'documents/'.Str::uuid().'.bin',
        ];
    }

    public function publie(): static
    {
        return $this->state(fn () => ['publie_le' => now()]);
    }

    public function retire(): static
    {
        return $this->state(fn () => [
            'publie_le' => now()->subDay(),
            'retire_le' => now(),
            'retire_par_user_id' => User::factory(),
        ]);
    }
}
