<?php

namespace Database\Factories;

use App\Models\Praticien;
use App\Models\Specialite;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Praticien>
 */
class PraticienFactory extends Factory
{
    protected $model = Praticien::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'specialite_id' => Specialite::factory(),
        ];
    }
}
