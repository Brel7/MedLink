<?php

namespace Database\Factories;

use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Praticien;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Disponibilite>
 */
class DisponibiliteFactory extends Factory
{
    protected $model = Disponibilite::class;

    public function definition(): array
    {
        return [
            'praticien_id' => Praticien::factory(),
            'clinique_id' => Clinique::factory(),
            'jour_semaine' => 1,
            'debut_minutes' => 480,
            'fin_minutes' => 720,
        ];
    }

    /** Rattache le praticien à la clinique de la plage, exigé par la clé étrangère composite. */
    public function configure(): static
    {
        return $this->afterMaking(function (Disponibilite $disponibilite) {
            Praticien::findOrFail($disponibilite->praticien_id)
                ->cliniques()
                ->syncWithoutDetaching([$disponibilite->clinique_id]);
        });
    }
}
