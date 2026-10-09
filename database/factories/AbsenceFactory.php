<?php

namespace Database\Factories;

use App\Models\Absence;
use App\Models\Praticien;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Absence>
 */
class AbsenceFactory extends Factory
{
    protected $model = Absence::class;

    public function definition(): array
    {
        $debut = now()->addWeek()->startOfDay();

        return [
            'praticien_id' => Praticien::factory(),
            'clinique_id' => null,
            'debut' => $debut,
            'fin' => $debut->copy()->addDay(),
        ];
    }
}
