<?php

namespace Database\Seeders;

use App\Agenda\Slot;
use App\Agenda\SlotCalculator;
use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\Alerte;
use App\Models\Maintenance;
use App\Models\Patient;
use App\Models\Praticien;
use App\Models\RegleAlerte;
use App\Models\RendezVous;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Back-office de démonstration (sous-projet 5, données fictives) : un compte du personnel sans rôle à
 * faire attribuer par le DSI, une alerte « consultations en rafale » non traitée, une maintenance annoncée
 * à J+3 et huit semaines d'activité passée pour le tableau de bord et l'export. Sans effet s'il a déjà tourné.
 */
class BackOfficeDemoSeeder extends Seeder
{
    public const SANS_ROLE = 'nouveau.personnel@demo.medlink.tn';

    /** Patients fictifs de l'activité passée : assez nombreux pour dépasser le seuil d'anonymat de l'export. */
    private const PATIENTS = [
        ['Amine', 'Trabelsi'], ['Salma', 'Gharbi'], ['Youssef', 'Mansour'], ['Ines', 'Jaziri'],
        ['Karim', 'Bouazizi'], ['Rim', 'Chebbi'], ['Mehdi', 'Ayari'], ['Olfa', 'Hamdi'],
        ['Walid', 'Sassi'], ['Hela', 'Ferchichi'], ['Skander', 'Mejri'], ['Asma', 'Dridi'],
    ];

    public function run(SlotCalculator $calculateur): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Les données de démonstration du back-office sont interdites en production.');
        }

        $this->compteSansRole();
        $this->alerte();
        $this->maintenance();
        $this->activite($calculateur);
    }

    /** Mot de passe aléatoire jamais affiché : le compte attend son rôle, puis un mot de passe temporaire. */
    private function compteSansRole(): void
    {
        $compte = User::firstOrCreate(['email' => self::SANS_ROLE], [
            'name' => 'Nouveau Personnel',
            'password' => Str::password(24),
            'status' => 'active',
            'must_change_password' => true,
        ]);
        // Comme un compte créé par l'administratif : l'adresse est vérifiée à la création.
        $compte->forceFill(['email_verified_at' => $compte->email_verified_at ?? now()])->save();
    }

    private function alerte(): void
    {
        $benali = User::where('email', 'dr.benali@demo.medlink.tn')->first();
        if ($benali === null || Alerte::exists()) {
            return;
        }

        $debut = now()->subMinutes(20)->startOfMinute();
        Alerte::create([
            'regle_code' => RegleAlerte::RAFALE_DOSSIERS,
            'user_id' => $benali->id,
            'cible' => 'user:'.$benali->id,
            'fenetre_debut' => $debut,
            'details' => ['dossiers_distincts' => 24, 'fenetre_minutes' => 10, 'seuil' => 20],
            'detectee_le' => $debut->addMinutes(10),
        ]);
    }

    private function maintenance(): void
    {
        $dsi = User::where('email', 'dsi@demo.medlink.tn')->first();
        if ($dsi === null || Maintenance::annoncees()->exists()) {
            return;
        }

        $debut = CarbonImmutable::now((string) config('medlink.agenda.timezone'))->addDays(3)->setTime(22, 0);
        Maintenance::create([
            'debut' => $debut->utc(),
            'fin' => $debut->addHours(2)->utc(),
            'message' => 'Mise à jour du serveur de la base de données.',
            'annoncee_par_user_id' => $dsi->id,
        ]);
    }

    /**
     * Huit semaines passées, jours ouvrés : un créneau ouvert sur deux est réservé ; environ un sur dix est
     * non honoré, un sur dix annulé, et une partie des annulations est reportée sur un créneau suivant.
     * Tirage à graine fixe : la démonstration donne les mêmes chiffres à chaque installation.
     */
    private function activite(SlotCalculator $calculateur): void
    {
        if (Patient::where('record_number', 'ML-800001')->exists()) {
            return;
        }

        $patients = collect(self::PATIENTS)->map(fn (array $nom, int $i) => Patient::create([
            'record_number' => sprintf('ML-8000%02d', $i + 1),
            'first_name' => $nom[0],
            'last_name' => $nom[1],
            'birth_date' => CarbonImmutable::create(1960 + 3 * $i, 1 + $i % 12, 10),
        ]));
        $auteur = User::where('email', 'admin.sousse@demo.medlink.tn')->value('id') ?? User::role(Role::Administratif->value)->value('id');
        $timezone = (string) config('medlink.agenda.timezone');
        $fin = CarbonImmutable::now($timezone)->startOfDay();
        $debut = $fin->subWeeks(8)->startOfWeek();
        mt_srand(2026);
        // Un patient n'a jamais deux rendez-vous qui se chevauchent (contrainte de la base), même chez deux praticiens.
        /** @var array<int, list<array{0: CarbonImmutable, 1: CarbonImmutable}>> $agendas */
        $agendas = [];
        $libre = function (int $patientId, Slot $creneau) use (&$agendas): bool {
            return collect($agendas[$patientId] ?? [])
                ->doesntContain(fn (array $pris) => $pris[0] < $creneau->end && $pris[1] > $creneau->start);
        };

        foreach (Praticien::with('specialite')->get() as $praticien) {
            $occupes = RendezVous::where('praticien_id', $praticien->id)->where('statut', '!=', StatutRendezVous::Annule->value)
                ->get(['debut', 'fin']);
            $libres = $calculateur->ouverts(collect([$praticien]), $debut, $fin)
                ->reject(fn (Slot $creneau) => $occupes->contains(fn (RendezVous $rdv) => $rdv->debut < $creneau->end && $rdv->fin > $creneau->start))
                ->values();
            $reporter = null;

            foreach ($libres as $creneau) {
                if ($reporter === null && mt_rand(1, 2) === 1) {
                    continue;
                }
                if ($reporter !== null && ! $libre($reporter->patient_id, $creneau)) {
                    $reporter = null;
                }
                $disponibles = $patients->filter(fn (Patient $patient) => $libre($patient->id, $creneau))->values();
                if ($reporter === null && $disponibles->isEmpty()) {
                    continue;
                }
                $tirage = mt_rand(1, 10);
                $patientId = $reporter->patient_id ?? $disponibles[mt_rand(0, $disponibles->count() - 1)]->id;
                $rdv = RendezVous::create([
                    'patient_id' => $patientId,
                    'praticien_id' => $praticien->id,
                    'clinique_id' => $creneau->cliniqueId,
                    'debut' => $creneau->start,
                    'fin' => $creneau->end,
                    'statut' => $reporter === null && $tirage === 1 ? StatutRendezVous::NonHonore : StatutRendezVous::Confirme,
                    'reserve_par_user_id' => $auteur,
                    'remplace_id' => $reporter?->id,
                ]);

                $reporter = null;
                if ($tirage === 2 || $tirage === 3) {
                    $rdv->update(['statut' => StatutRendezVous::Annule, 'annule_par' => Role::Patient, 'annule_le' => $creneau->start->subDay()]);
                    // Une annulation sur deux est reportée sur le créneau libre suivant.
                    $reporter = $tirage === 2 ? $rdv : null;
                } else {
                    $agendas[$patientId][] = [$creneau->start, $creneau->end];
                }
            }
        }
    }
}
