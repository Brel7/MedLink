<?php

namespace Database\Factories;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Patient>
 */
class PatientFactory extends Factory
{
    protected $model = Patient::class;

    public function definition(): array
    {
        return [
            'record_number' => 'ML-'.fake()->unique()->numerify('######'),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'birth_date' => fake()->date('Y-m-d', '-18 years'),
            'phone' => null,
            'identite_controlee_le' => now(),
        ];
    }

    /** Dossier dont l'identité n'a pas encore été contrôlée sur pièce (RG-09). */
    public function nonControle(): static
    {
        return $this->state(['identite_controlee_le' => null, 'identite_controlee_par_user_id' => null]);
    }
}
