<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\Clinique;
use App\Models\Patient;
use App\Models\Praticien;
use App\Models\RendezVous;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Rendez-vous confirmé dans une semaine, praticien rattaché à la clinique.
 *
 * @extends Factory<RendezVous>
 */
class RendezVousFactory extends Factory
{
    protected $model = RendezVous::class;

    public function definition(): array
    {
        $debut = now()->addWeek()->startOfDay()->addHours(8);

        return [
            'patient_id' => Patient::factory(),
            'praticien_id' => Praticien::factory(),
            'clinique_id' => Clinique::factory(),
            'debut' => $debut,
            'fin' => $debut->copy()->addMinutes(20),
            'motif' => null,
            'statut' => StatutRendezVous::Confirme,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (RendezVous $rdv) {
            $rdv->praticien->cliniques()->syncWithoutDetaching([$rdv->clinique_id]);
        });
    }

    public function annule(Role $par = Role::Patient): static
    {
        return $this->state(fn () => [
            'statut' => StatutRendezVous::Annule,
            'annule_par' => $par,
            'annule_le' => now(),
        ]);
    }

    public function passe(): static
    {
        return $this->state(function () {
            $debut = now()->subWeek()->startOfDay()->addHours(8);

            return ['debut' => $debut, 'fin' => $debut->copy()->addMinutes(20)];
        });
    }
}
