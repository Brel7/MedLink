<?php

use App\Administration\ReauthentificationTotp;
use App\Audit\AuditResult;
use App\Audit\LibellesActions;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Finder\Finder;

/** DSI-02, spec SP5 R8 : le journal se consulte filtré, en lecture seule, et chaque consultation est journalisée. */
beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->dsi = userWithRole(Role::Dsi);
    // Les identifiants des entrées renvoyées, du plus récent au plus ancien.
    $this->ids = fn (Assert $page) => collect($page->toArray()['props']['entrees']['data'])->pluck('id')->all();
});

it('filters by record number, finding subject and context rows', function () {
    $patient = Patient::factory()->create(['record_number' => 'ML-000042']);
    $autre = Patient::factory()->create();
    $praticien = userWithRole(Role::Praticien);

    // Même identifiant, mais sujet d'un autre type : ne correspond pas.
    $homonyme = User::factory()->create(['id' => $patient->id + 1000]);
    $sujet = AuditLog::factory()->create(['action' => 'patient.viewed', 'subject_type' => $patient->getMorphClass(), 'subject_id' => (string) $patient->id]);
    $contexte = AuditLog::factory()->create(['action' => 'rendez_vous.created', 'subject_type' => 'App\Models\RendezVous', 'subject_id' => '9', 'context' => ['patient_id' => $patient->id]]);
    $dossier = AuditLog::factory()->dossierConsulte($patient, $praticien)->create();
    AuditLog::factory()->dossierConsulte($autre, $praticien)->create();
    AuditLog::factory()->create(['action' => 'account.created', 'subject_type' => $homonyme->getMorphClass(), 'subject_id' => (string) $patient->id]);
    AuditLog::factory()->create(['action' => 'auth.login']);

    $this->actingAs($this->dsi)->get(route('dsi.journal.index', ['dossier' => 'ml-000042']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => expect(($this->ids)($page))->toBe([$dossier->id, $contexte->id, $sujet->id]));
});

it('filters by email, action domain, result and period', function () {
    $karim = User::factory()->create(['email' => 'karim.test@medlink.tn']);
    $autre = User::factory()->create(['email' => 'autre@medlink.tn']);
    $debut = now('Africa/Tunis')->startOfDay()->subDays(3);

    // Les échecs de connexion n'ont pas d'auteur : le compte visé est le sujet de la ligne (comme Fortify les écrit).
    $cible = AuditLog::factory()->connexionEchouee($karim)->create(['created_at' => $debut->copy()->addHours(2)->utc()]);
    AuditLog::factory()->par($karim)->create(['action' => 'auth.login', 'created_at' => $debut->copy()->addHours(2)->utc()]);
    AuditLog::factory()->connexionEchouee($autre)->create(['created_at' => $debut->copy()->addHours(2)->utc()]);
    AuditLog::factory()->connexionEchouee($karim)->create(['created_at' => $debut->copy()->subMinute()->utc()]);
    AuditLog::factory()->connexionEchouee($karim)->create(['created_at' => $debut->copy()->addDays(2)->utc()]);

    $filtres = [
        'email' => 'KARIM.test',
        'action' => 'auth.',
        'resultat' => 'failed',
        'du' => $debut->toDateString(),
        'au' => $debut->copy()->addDay()->toDateString(),
    ];

    $this->actingAs($this->dsi)->get(route('dsi.journal.index', $filtres))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => expect(($this->ids)($page))->toBe([$cible->id]));

    // Action exacte : seul « auth.login » ressort.
    $this->actingAs($this->dsi)->get(route('dsi.journal.index', ['action' => 'auth.login']))
        ->assertInertia(fn (Assert $page) => $page->where('entrees.data.0.action', 'auth.login')->where('entrees.data.0.libelle', LibellesActions::libelle('auth.login')));
});

it('finds by email what the account did and what it underwent', function () {
    $karim = userWithRole(Role::Praticien, ['email' => 'dr.karim@medlink.tn']);
    $autre = userWithRole(Role::Praticien, ['email' => 'dr.autre@medlink.tn']);
    $derniere = fn () => (int) AuditLog::query()->max('id');

    // Action faite par le compte : il en est l'auteur.
    AuditLog::factory()->dossierConsulte(7, $karim)->create();

    // Échecs de connexion jusqu'au verrouillage, par le vrai formulaire : ni auteur, le compte est le sujet.
    foreach (range(1, 5) as $essai) {
        $this->post(route('login.store'), ['email' => 'dr.karim@medlink.tn', 'password' => 'pas-le-bon']);
    }

    // Bruit : échec d'un autre compte, échec d'une adresse inconnue qui ressemble au filtre,
    // ligne dont le sujet n'est pas un compte mais porte le même identifiant.
    $this->post(route('login.store'), ['email' => 'dr.autre@medlink.tn', 'password' => 'pas-le-bon']);
    $echecAutre = $derniere();
    $this->post(route('login.store'), ['email' => 'dr.karim.inconnu@medlink.tn', 'password' => 'pas-le-bon']);
    $echecInconnu = $derniere();
    $homonyme = AuditLog::factory()->dossierConsulte($karim->id, $autre)->create();

    // Action subie : le DSI réinitialise son MFA (auteur : le DSI).
    $this->actingAs($this->dsi)->withSession([ReauthentificationTotp::SESSION => now()->getTimestamp()])
        ->post(route('dsi.roles.reset-mfa', $karim))->assertRedirect();

    $this->actingAs($this->dsi)->get(route('dsi.journal.index', ['email' => 'DR.KARIM']))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($echecAutre, $echecInconnu, $homonyme) {
            $lignes = collect($page->toArray()['props']['entrees']['data']);

            expect($lignes->countBy('action')->all())->toMatchArray([
                'mfa.reset' => 1, 'auth.locked' => 1, 'auth.login_failed' => 5, 'dossier.viewed' => 1,
            ])
                ->and($lignes)->toHaveCount(8)
                ->and(array_intersect($lignes->pluck('id')->all(), [$echecAutre, $echecInconnu, $homonyme->id]))->toBe([])
                ->and($lignes->pluck('action')->first())->toBe('mfa.reset');
        });
});

it('treats the end date as the whole Tunis day', function () {
    $minuit = now('Africa/Tunis')->startOfDay()->subDay()->setTime(23, 30);
    $dedans = AuditLog::factory()->create(['created_at' => $minuit->copy()->utc()]);
    AuditLog::factory()->create(['created_at' => $minuit->copy()->addHour()->utc()]);

    $this->actingAs($this->dsi)->get(route('dsi.journal.index', ['du' => $minuit->toDateString(), 'au' => $minuit->toDateString()]))
        ->assertInertia(fn (Assert $page) => expect(($this->ids)($page))->toBe([$dedans->id]));
});

it('lists newest first, fifty per page', function () {
    AuditLog::factory()->count(55)->create();

    $this->actingAs($this->dsi)->get(route('dsi.journal.index'))
        ->assertInertia(function (Assert $page) {
            $ids = ($this->ids)($page);

            expect($ids)->toHaveCount(50)
                ->and($ids)->toBe(collect($ids)->sortDesc()->values()->all());
            $page->where('entrees.last_page', 2);
        });
});

it('logs each consultation with its filters', function () {
    $this->actingAs($this->dsi)->get(route('dsi.journal.index', ['action' => 'auth.', 'resultat' => 'failed', 'email' => '', 'page' => 1]))->assertOk();

    $ligne = AuditLog::where('action', 'audit.viewed')->sole();
    expect($ligne->user_id)->toBe($this->dsi->id)
        ->and($ligne->result)->toBe(AuditResult::Success)
        ->and($ligne->context['filtres'])->toBe(['action' => 'auth.', 'resultat' => 'failed']);

    $this->actingAs($this->dsi)->get(route('dsi.journal.index'))->assertOk();
    expect(AuditLog::where('action', 'audit.viewed')->count())->toBe(2);
});

it('rejects an inverted or longer than one year period', function (string $du, string $au) {
    $this->actingAs($this->dsi)->getJson(route('dsi.journal.index', ['du' => $du, 'au' => $au]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('au');

    expect(AuditLog::where('action', 'audit.viewed')->count())->toBe(0);
})->with([
    'fin avant début' => ['2026-05-10', '2026-05-09'],
    'plus d’un an' => ['2025-01-01', '2026-06-01'],
]);

it('rejects forged or impossible filters', function (array $filtres) {
    $this->actingAs($this->dsi)->getJson(route('dsi.journal.index', $filtres))->assertUnprocessable();
})->with([
    'date inexistante' => [['du' => '2026-02-30']],
    'date en tableau' => [['du' => ['2026-01-01']]],
    'résultat inconnu' => [['resultat' => 'perdu']],
    'action inconnue' => [['action' => 'rien.du.tout']],
    'email en tableau' => [['email' => ['a']]],
]);

it('accepts a full year', function () {
    $this->actingAs($this->dsi)->get(route('dsi.journal.index', ['du' => '2026-01-01', 'au' => '2026-12-31']))->assertOk();
});

it('shows an empty list for an unknown record number', function () {
    AuditLog::factory()->create(['action' => 'dossier.viewed', 'context' => ['patient_id' => 1]]);

    $this->actingAs($this->dsi)->get(route('dsi.journal.index', ['dossier' => 'ML-999999']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('entrees.data', 0));
});

it('never shows a patient name', function () {
    // Nom fixe : un nom tiré au hasard peut se retrouver dans le nom ou l'email d'un autre compte de la page.
    $patient = Patient::factory()->create(['first_name' => 'Zéphyrine', 'last_name' => 'Quarantotto']);
    AuditLog::factory()->dossierConsulte($patient)->create();

    $this->actingAs($this->dsi)->get(route('dsi.journal.index'))->assertOk()
        ->assertInertia(function (Assert $page) use ($patient) {
            $json = json_encode($page->toArray()['props'], JSON_THROW_ON_ERROR);
            expect($json)->not->toContain($patient->last_name)->not->toContain($patient->first_name);
        });
});

it('has no write route', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'dsi.journal.'));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        expect(array_diff($route->methods(), ['GET', 'HEAD']))->toBe([]);
    }
});

it('forbids the journal to every other role', function (Role $role) {
    $this->actingAs(userWithRole($role))->get(route('dsi.journal.index'))->assertForbidden();
    expect(AuditLog::where('action', 'audit.viewed')->count())->toBe(0);
})->with([Role::Patient, Role::Praticien, Role::Administratif]);

it('labels every action recorded in the code', function () {
    $fichiers = collect(iterator_to_array(Finder::create()->files()->name('*.php')->in(base_path('app')), false))
        ->map(fn ($fichier) => $fichier->getPathname())
        ->push(base_path('bootstrap/app.php'));
    $manquantes = [];
    $trouvees = 0;

    foreach ($fichiers as $fichier) {
        // Le premier argument de record() : une chaîne, ou deux chaînes dans une expression conditionnelle.
        if (preg_match_all('/->record\(([^,)]+)/', (string) file_get_contents($fichier), $appels) < 1) {
            continue;
        }

        foreach ($appels[1] as $argument) {
            preg_match_all("/'([a-z_.-]+)'/", $argument, $actions);
            foreach ($actions[1] as $action) {
                $trouvees++;
                if (! LibellesActions::connue($action)) {
                    $manquantes[] = $action;
                }
            }
        }
    }

    expect($trouvees)->toBeGreaterThan(40)
        ->and(array_values(array_unique($manquantes)))->toBe([]);
});

it('labels every action of the sub-project in French', function (string $action) {
    expect(LibellesActions::connue($action))->toBeTrue()
        ->and(LibellesActions::libelle($action))->not->toBe($action);
})->with([
    'account.created', 'account.reactivated', 'account.temporary_password_issued', 'account.deactivated',
    'patient.created', 'patient.identity_verified', 'activation.code_issued', 'role.assigned', 'role.revoked',
    'mfa.reset', 'reauth.succeeded', 'reauth.failed', 'audit.viewed', 'alert.raised', 'alert.resolved',
    'alert_rule.updated', 'stats.viewed', 'stats.exported', 'maintenance.scheduled', 'maintenance.cancelled',
    'backup.created', 'backup.failed', 'backup.verified', 'backup.restore_tested', 'system_check.changed',
    'access.denied',
]);

it('groups the actions by domain without losing or duplicating one', function () {
    $toutes = collect(LibellesActions::domaines())->flatten();

    expect($toutes->duplicates()->all())->toBe([])
        ->and($toutes->sort()->values()->all())->toBe(collect(LibellesActions::actions())->sort()->values()->all());
});

it('falls back to the raw action for an unknown one', function () {
    expect(LibellesActions::libelle('inconnue.action'))->toBe('inconnue.action');
});
