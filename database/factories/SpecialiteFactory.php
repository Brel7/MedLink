<?php

namespace Database\Factories;

use App\Models\Specialite;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Specialite>
 */
class SpecialiteFactory extends Factory
{
    protected $model = Specialite::class;

    public function definition(): array
    {
        return [
            'libelle' => 'Spécialité '.fake()->unique()->numberBetween(1, 99999),
            'duree_minutes' => 20,
            'active' => true,
        ];
    }
}
