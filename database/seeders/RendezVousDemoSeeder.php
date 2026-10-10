<?php

namespace Database\Seeders;

use App\Agenda\Slot;
use App\Agenda\SlotCalculator;
use App\Enums\StatutRendezVous;
use App\Models\Praticien;
use App\Models\RendezVous;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Rendez-vous de démonstration (données fictives) : trois à venir pour le patient de démo, sur des
 * créneaux réellement libres et à plus de 24 h (donc modifiables en ligne), et un passé non honoré.
 * Sans effet si le dossier a déjà des rendez-vous.
 */
class RendezVousDemoSeeder extends Seeder
{
    /** [email du praticien, motif chiffré en base] */
    private const A_VENIR = [
        ['dr.benali@demo.medlink.tn', 'Renouvellement d’ordonnance'],
        ['dr.haddad@demo.medlink.tn', 'Essoufflement à l’effort depuis deux semaines'],
        ['dr.benali@demo.medlink.tn', null],
    ];

    public function run(SlotCalculator $calculateur): void
    {
        $compte = User::where('email', 'patient@demo.medlink.tn')->first();
        $patient = $compte?->patient;

        if ($compte === null || $patient === null || $patient->rendezVous()->exists()) {
            return;
        }

        $timezone = (string) config('medlink.agenda.timezone');
        $apres = CarbonImmutable::now($timezone)->addDays(2)->startOfDay();

        foreach (self::A_VENIR as [$email, $motif]) {
            $praticien = User::where('email', $email)->first()?->praticien;
            /** @var Slot|null $creneau */
            $creneau = $praticien === null ? null : $calculateur->slots(collect([$praticien]), $apres, $apres->addWeeks(3))->first();

            if ($praticien === null || $creneau === null) {
                continue;
            }

            $this->creer($praticien, $patient->id, $compte->id, $creneau->cliniqueId, $creneau->start, $creneau->end, $motif, StatutRendezVous::Confirme);
            // Le suivant un autre jour : l'agenda de démonstration reste lisible.
            $apres = $creneau->start->addDay()->startOfDay();
        }

        $benali = User::where('email', 'dr.benali@demo.medlink.tn')->first()?->praticien;
        $clinique = $benali?->cliniques()->first();

        if ($benali !== null && $clinique !== null) {
            $debut = CarbonImmutable::now($timezone)->subWeek()->startOfDay()->setTime(9, 0);
            $this->creer($benali, $patient->id, $compte->id, $clinique->id, $debut, $debut->addMinutes($benali->specialite->duree_minutes), null, StatutRendezVous::NonHonore);
        }
    }

    private function creer(Praticien $praticien, int $patientId, int $auteurId, int $cliniqueId, CarbonImmutable $debut, CarbonImmutable $fin, ?string $motif, StatutRendezVous $statut): void
    {
        RendezVous::create([
            'patient_id' => $patientId,
            'praticien_id' => $praticien->id,
            'clinique_id' => $cliniqueId,
            'debut' => $debut,
            'fin' => $fin,
            'motif' => $motif,
            'statut' => $statut,
            'reserve_par_user_id' => $auteurId,
        ]);
    }
}
