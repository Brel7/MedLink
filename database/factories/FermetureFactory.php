<?php

namespace Database\Factories;

use App\Models\Clinique;
use App\Models\Fermeture;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Fermeture>
 */
class FermetureFactory extends Factory
{
    protected $model = Fermeture::class;

    public function definition(): array
    {
        return [
            'clinique_id' => Clinique::factory(),
            'date' => now()->addWeeks(2)->toDateString(),
            'libelle' => 'Fermeture exceptionnelle',
        ];
    }
}
