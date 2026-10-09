<?php

namespace Database\Factories;

use App\Models\Clinique;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Clinique>
 */
class CliniqueFactory extends Factory
{
    protected $model = Clinique::class;

    public function definition(): array
    {
        $ville = fake()->unique()->city();

        return [
            'nom' => $ville,
            'ville' => $ville,
            'adresse' => fake()->streetAddress(),
            'couleur' => strtoupper(fake()->hexColor()),
            'active' => true,
        ];
    }
}
