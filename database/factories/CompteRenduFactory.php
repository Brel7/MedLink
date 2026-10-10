<?php

namespace Database\Factories;

use App\Models\CompteRendu;
use App\Models\CompteRenduVersion;
use App\Models\Patient;
use App\Models\Praticien;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Compte-rendu avec sa version 1.
 *
 * @extends Factory<CompteRendu>
 */
class CompteRenduFactory extends Factory
{
    protected $model = CompteRendu::class;

    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'praticien_id' => Praticien::factory(),
            'rendez_vous_id' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(fn (CompteRendu $compteRendu) => CompteRenduVersion::create([
            'compte_rendu_id' => $compteRendu->id,
            'numero' => 1,
            'contenu' => 'Examen clinique sans particularité. Tension 12/8.',
        ]));
    }
}
