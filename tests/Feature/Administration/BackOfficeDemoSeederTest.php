<?php

use App\Enums\StatutRendezVous;
use App\Models\Alerte;
use App\Models\AuditLog;
use App\Models\Maintenance;
use App\Models\RendezVous;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AgendaDemoSeeder;
use Database\Seeders\BackOfficeDemoSeeder;
use Database\Seeders\DemoStaffSeeder;
use Database\Seeders\PatientRecordSeeder;
use Database\Seeders\ReferentielSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;

/** Données de démonstration du sous-projet 5 (fictives) : idempotentes, sans mot de passe journalisé. */
beforeEach(function () {
    DB::statement("select setval('patients_record_seq', 101, false)");
    $this->seed([RoleSeeder::class, PatientRecordSeeder::class, DemoStaffSeeder::class, ReferentielSeeder::class, AgendaDemoSeeder::class]);
});

it('seeds the back-office demo once, whatever the number of runs', function () {
    $this->seed(BackOfficeDemoSeeder::class);
    $comptes = [User::count(), Alerte::count(), Maintenance::count(), RendezVous::count()];

    $this->seed(BackOfficeDemoSeeder::class);

    expect([User::count(), Alerte::count(), Maintenance::count(), RendezVous::count()])->toBe($comptes);
});

it('creates a staff account without role that must change its password', function () {
    $this->seed(BackOfficeDemoSeeder::class);

    $compte = User::where('email', BackOfficeDemoSeeder::SANS_ROLE)->sole();

    // Créé par le personnel comme dans le vrai parcours : email déjà vérifié, la connexion ne bute pas.
    expect($compte->roles)->toBeEmpty()
        ->and($compte->email_verified_at)->not->toBeNull()
        ->and($compte->must_change_password)->toBeTrue()
        ->and($compte->password)->not->toBe(DemoStaffSeeder::PASSWORD);
});

it('raises an alert, announces a maintenance in three days and fills eight weeks of activity', function () {
    $this->seed(BackOfficeDemoSeeder::class);

    $maintenance = Maintenance::annoncees()->sole();
    $passes = RendezVous::where('debut', '<', now())->where('debut', '>=', now()->subWeeks(8)->startOfWeek());
    $semaines = (clone $passes)->get()->map(fn (RendezVous $rdv) => $rdv->debut->format('o-W'))->unique();

    expect(Alerte::whereNull('traitee_le')->count())->toBe(1)
        ->and(now()->diffInDays($maintenance->debut))->toBeGreaterThanOrEqual(2.9)
        ->and($semaines->count())->toBeGreaterThanOrEqual(8)
        ->and((clone $passes)->where('statut', StatutRendezVous::NonHonore)->exists())->toBeTrue()
        ->and((clone $passes)->where('statut', StatutRendezVous::Annule)->exists())->toBeTrue()
        ->and((clone $passes)->whereNotNull('remplace_id')->exists())->toBeTrue();
});

it('never writes a password to the audit log', function () {
    $this->seed(BackOfficeDemoSeeder::class);

    $journal = AuditLog::all()->pluck('context')->toJson();

    expect($journal)->not->toContain(DemoStaffSeeder::PASSWORD)
        ->and($journal)->not->toContain('password');
});

it('refuses to seed the back-office demo in production', function () {
    app()->detectEnvironment(fn () => 'production');

    app()->call([app(BackOfficeDemoSeeder::class), 'run']);
})->throws(RuntimeException::class, 'interdites en production');

afterEach(fn () => CarbonImmutable::setTestNow());
