<?php

use App\Enums\Role;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Fermeture;
use App\Models\Specialite;
use App\Models\Trajet;
use App\Models\User;
use Database\Seeders\AgendaDemoSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Support\Carbon;

beforeEach(fn () => Carbon::setTestNow('2026-10-09 12:00'));

it('seeds the three clinics, three specialties and closures idempotently', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(ReferentielSeeder::class);

    expect(Clinique::count())->toBe(3)
        ->and(Clinique::pluck('nom')->sort()->values()->all())->toBe(['Sfax', 'Sousse', 'Tunis'])
        ->and(Specialite::pluck('duree_minutes', 'libelle')->all())
        ->toEqual(['Médecine générale' => 20, 'Cardiologie' => 30, 'Pédiatrie' => 20]);

    $dates = Fermeture::pluck('date')->map->toDateString()->unique()->sort()->values()->all();
    expect($dates)->toBe(['2026-10-15', '2026-12-17', '2027-01-01', '2027-03-20'])
        ->and(Fermeture::count())->toBe(12);
});

it('gives practitioner records to the demo practitioners', function () {
    $this->seed(DatabaseSeeder::class);

    $fiche = fn (string $email) => User::where('email', $email)->sole()->praticien;
    $cliniques = fn (string $email) => $fiche($email)->cliniques->pluck('nom')->sort()->values()->all();

    expect($fiche('dr.benali@demo.medlink.tn')->specialite->libelle)->toBe('Médecine générale')
        ->and($cliniques('dr.benali@demo.medlink.tn'))->toBe(['Sfax', 'Sousse', 'Tunis'])
        ->and($fiche('dr.haddad@demo.medlink.tn')->specialite->libelle)->toBe('Cardiologie')
        ->and($cliniques('dr.haddad@demo.medlink.tn'))->toBe(['Sfax', 'Sousse'])
        ->and($fiche('praticien.sans-mfa@demo.medlink.tn')->specialite->libelle)->toBe('Pédiatrie')
        ->and($cliniques('praticien.sans-mfa@demo.medlink.tn'))->toBe(['Tunis']);
});

it('grants referentiel and agenda permissions by role', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = userWithRole(Role::Administratif);
    $praticien = userWithRole(Role::Praticien);

    expect($admin->can('referentiel.manage'))->toBeTrue()
        ->and($admin->can('agenda.view-any'))->toBeTrue()
        ->and($admin->can('disponibilites.manage-own'))->toBeFalse()
        ->and($praticien->can('disponibilites.manage-own'))->toBeTrue()
        ->and($praticien->can('agenda.view-own'))->toBeTrue()
        ->and($praticien->can('referentiel.manage'))->toBeFalse();
});

it('seeds demo weekly ranges and one absence idempotently', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(AgendaDemoSeeder::class);

    $benali = User::where('email', 'dr.benali@demo.medlink.tn')->sole()->praticien;

    expect($benali->disponibilites()->count())->toBe(5)
        ->and($benali->disponibilites()->with('clinique')->get()->pluck('clinique.nom')->unique()->sort()->values()->all())
        ->toBe(['Sfax', 'Sousse', 'Tunis'])
        ->and($benali->absences()->count())->toBe(1)
        ->and(Disponibilite::count())->toBe(9);
});

it('seeds travel times between the three clinics', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(ReferentielSeeder::class);

    $minutes = fn (string $a, string $b) => Trajet::minutesEntre(
        Clinique::where('nom', $a)->value('id'),
        Clinique::where('nom', $b)->value('id'),
    );

    expect(Trajet::count())->toBe(3)
        ->and($minutes('Tunis', 'Sousse'))->toBe(180)
        ->and($minutes('Sfax', 'Sousse'))->toBe(180)
        ->and($minutes('Sfax', 'Tunis'))->toBe(210);
});

it('grants appointment permissions by role', function () {
    $this->seed(DatabaseSeeder::class);

    $patient = userWithRole(Role::Patient);
    $praticien = userWithRole(Role::Praticien);
    $admin = userWithRole(Role::Administratif);

    expect($patient->can('rendez-vous.book-own'))->toBeTrue()
        ->and($patient->can('rendez-vous.manage-any'))->toBeFalse()
        ->and($praticien->can('rendez-vous.manage-own'))->toBeTrue()
        ->and($praticien->can('rendez-vous.book-own'))->toBeFalse()
        ->and($admin->can('rendez-vous.manage-any'))->toBeTrue()
        ->and($admin->can('rendez-vous.manage-own'))->toBeFalse();
});

it('grants medical record permissions to practitioners and patients only', function () {
    $this->seed(DatabaseSeeder::class);

    $patient = userWithRole(Role::Patient);
    $praticien = userWithRole(Role::Praticien);
    $admin = userWithRole(Role::Administratif);
    $dsi = userWithRole(Role::Dsi);

    expect($praticien->can('dossier.access-own'))->toBeTrue()
        ->and($patient->can('documents.view-own'))->toBeTrue()
        ->and($patient->can('dossier.access-own'))->toBeFalse()
        ->and($praticien->can('documents.view-own'))->toBeFalse()
        ->and($admin->can('dossier.access-own'))->toBeFalse()
        ->and($admin->can('documents.view-own'))->toBeFalse()
        ->and($dsi->can('dossier.access-own'))->toBeFalse()
        ->and($dsi->can('documents.view-own'))->toBeFalse();
});

it('grants back-office permissions to the administratif and the DSI only', function () {
    $this->seed(DatabaseSeeder::class);

    $parRole = [
        'administratif' => ['comptes.manage', 'dossiers-patients.manage', 'statistiques.view'],
        'dsi' => ['roles.manage', 'audit.view', 'alertes.manage', 'maintenance.manage', 'supervision.view'],
    ];
    $toutes = array_merge(...array_values($parRole));

    foreach (Role::cases() as $role) {
        $compte = userWithRole($role);
        foreach ($toutes as $permission) {
            expect($compte->can($permission))->toBe(in_array($permission, $parRole[$role->value] ?? [], true), "{$role->value} / {$permission}");
        }
    }
});
