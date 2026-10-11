<?php

use App\Alertes\AnalyseurAlertes;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Alerte;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\RegleAlerte;
use App\Models\User;
use App\Notifications\Securite\AlerteSecurite;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Facades\Notification;

/** DSI-03, spec SP5 R9 : trois règles lisent le journal, une alerte n'est levée qu'une fois par règle, cible et fenêtre. */
beforeEach(function () {
    $this->seed(RoleSeeder::class);
    // Jeudi 15 octobre 2026, 10:00 à Tunis (UTC+1 toute l'année).
    $this->maintenant = CarbonImmutable::parse('2026-10-15 10:00:00', 'Africa/Tunis');
    $this->travelTo($this->maintenant);
    $this->analyser = fn () => app(AnalyseurAlertes::class)->analyser(CarbonImmutable::now());
    $this->consulter = function (int $dossiers, User $praticien, int $minutesAvant = 2): void {
        foreach (range(1, $dossiers) as $numero) {
            AuditLog::factory()->dossierConsulte($numero, $praticien)->create(['created_at' => $this->maintenant->subMinutes($minutesAvant)->utc()]);
        }
    };
    $this->echouer = function (int $fois, string $ip, int $minutesAvant = 3): void {
        AuditLog::factory()->count($fois)->create([
            'action' => 'auth.login_failed', 'result' => 'failed', 'ip' => $ip, 'created_at' => $this->maintenant->subMinutes($minutesAvant)->utc(),
        ]);
    };
    // Connexion à l'heure de Tunis donnée ; l'horloge avance d'une minute pour qu'elle soit récente.
    $this->seConnecter = function (User $user, string $heure, string $ip = '10.0.0.1', string $jour = '2026-10-15'): void {
        $instant = CarbonImmutable::parse("$jour $heure:00", 'Africa/Tunis');
        $this->travelTo($instant->addMinute());
        AuditLog::factory()->par($user)->create(['action' => 'auth.login', 'ip' => $ip, 'created_at' => $instant->utc()]);
    };
    $this->connexionPassee = fn (User $user, int $jours, string $ip = '10.0.0.1') => AuditLog::factory()->par($user)->create([
        'action' => 'auth.login', 'ip' => $ip, 'created_at' => $this->maintenant->subDays($jours)->utc(),
    ]);
});

it('seeds the three rules with the configured thresholds', function () {
    $regles = RegleAlerte::query()->orderBy('code')->get()->keyBy('code');

    expect($regles->keys()->all())->toBe(['connexion_inhabituelle', 'echecs_connexion', 'rafale_dossiers'])
        ->and($regles['rafale_dossiers']->seuil)->toBe(20)
        ->and($regles['rafale_dossiers']->fenetre_minutes)->toBe(10)
        ->and($regles['echecs_connexion']->seuil)->toBe(10)
        ->and($regles['echecs_connexion']->fenetre_minutes)->toBe(15)
        ->and($regles['connexion_inhabituelle']->parametres)->toMatchArray(['debut' => '06:00', 'fin' => '22:00', 'historique_jours' => 90])
        ->and($regles->every(fn (RegleAlerte $regle) => $regle->active))->toBeTrue();
});

it('raises a burst alert above 20 distinct records in 10 minutes, not at 20', function (int $dossiers, int $attendues) {
    $praticien = userWithRole(Role::Praticien);
    ($this->consulter)($dossiers, $praticien);

    expect(($this->analyser)())->toBe($attendues)
        ->and(Alerte::count())->toBe($attendues);

    if ($attendues === 1) {
        $alerte = Alerte::sole();
        expect($alerte->regle_code)->toBe('rafale_dossiers')
            ->and($alerte->user_id)->toBe($praticien->id)
            ->and($alerte->details)->toMatchArray(['dossiers_distincts' => 21, 'seuil' => 20, 'fenetre_minutes' => 10])
            ->and($alerte->traitee_le)->toBeNull();
    }
})->with([
    'au seuil' => [20, 0],
    'au-delà' => [21, 1],
]);

it('counts distinct records, not views, and only inside the window', function () {
    $praticien = userWithRole(Role::Praticien);
    $autre = userWithRole(Role::Praticien);

    // 30 ouvertures du même dossier ; 15 dossiers ouverts il y a 11 minutes ; 10 dossiers répartis sur deux comptes.
    AuditLog::factory()->count(30)->dossierConsulte(1, $praticien)->create(['created_at' => $this->maintenant->subMinute()->utc()]);
    ($this->consulter)(15, $praticien, 11);
    ($this->consulter)(11, $praticien, 3);
    ($this->consulter)(10, $autre, 3);

    expect(($this->analyser)())->toBe(0);
});

it('uses the threshold stored in the database', function () {
    $praticien = userWithRole(Role::Praticien);
    ($this->consulter)(6, $praticien);
    RegleAlerte::where('code', 'rafale_dossiers')->update(['seuil' => 5]);

    expect(($this->analyser)())->toBe(1);
});

it('raises a failure alert at 10 failed logins from one IP in 15 minutes', function (int $echecs, int $attendues) {
    ($this->echouer)($echecs, '203.0.113.7');
    // Bruit : neuf échecs d'une autre adresse, un échec trop ancien.
    ($this->echouer)(9, '203.0.113.8');
    ($this->echouer)(5, '203.0.113.9', 16);

    expect(($this->analyser)())->toBe($attendues);

    if ($attendues === 1) {
        $alerte = Alerte::sole();
        expect($alerte->regle_code)->toBe('echecs_connexion')
            ->and($alerte->ip)->toBe('203.0.113.7')
            ->and($alerte->details)->toMatchArray(['echecs' => 10, 'seuil' => 10, 'fenetre_minutes' => 15]);
    }
})->with([
    'sous le seuil' => [9, 0],
    'au seuil' => [10, 1],
]);

it('raises a failure alert on any account lockout', function () {
    $verrouille = userWithRole(Role::Praticien);
    AuditLog::factory()->create([
        'action' => 'auth.locked', 'result' => 'denied', 'ip' => '203.0.113.7',
        'subject_type' => $verrouille->getMorphClass(), 'subject_id' => (string) $verrouille->id,
        'context' => ['minutes' => 15], 'created_at' => $this->maintenant->subMinutes(4)->utc(),
    ]);

    expect(($this->analyser)())->toBe(1);

    $alerte = Alerte::sole();
    expect($alerte->regle_code)->toBe('echecs_connexion')
        ->and($alerte->user_id)->toBe($verrouille->id)
        ->and($alerte->ip)->toBe('203.0.113.7')
        ->and($alerte->details)->toMatchArray(['verrouillage' => true]);

    // Le même verrouillage n'est pas relevé à l'analyse suivante.
    $this->travelTo($this->maintenant->addMinutes(5));
    expect(($this->analyser)())->toBe(0);
});

it('raises an unusual login alert outside 06:00-22:00 Tunis time', function (string $heure, bool $alerte) {
    $user = userWithRole(Role::Praticien);
    ($this->connexionPassee)($user, 1);
    ($this->seConnecter)($user, $heure);

    expect(($this->analyser)())->toBe($alerte ? 1 : 0);

    if ($alerte) {
        $trouvee = Alerte::sole();
        expect($trouvee->regle_code)->toBe('connexion_inhabituelle')
            ->and($trouvee->user_id)->toBe($user->id)
            ->and($trouvee->ip)->toBe('10.0.0.1')
            ->and($trouvee->details)->toMatchArray(['motifs' => ['heure']]);
    }
})->with([
    '23:30 hors plage' => ['23:30', true],
    '21:30 dans la plage' => ['21:30', false],
    '05:59 avant la plage' => ['05:59', true],
    '06:00 début de plage' => ['06:00', false],
    '22:00 fin de plage' => ['22:00', true],
    '00:15 après minuit' => ['00:15', true],
]);

it('uses the hours stored in the rule, falling back on the configuration', function (array $parametres, string $heure, bool $alerte) {
    RegleAlerte::where('code', 'connexion_inhabituelle')->update(['parametres' => json_encode($parametres, JSON_THROW_ON_ERROR)]);
    $user = userWithRole(Role::Praticien);
    ($this->connexionPassee)($user, 1);
    ($this->seConnecter)($user, $heure);

    expect(($this->analyser)())->toBe($alerte ? 1 : 0);
})->with([
    'plage 06:00–00:00, 23:30' => [['debut' => '06:00', 'fin' => '00:00', 'historique_jours' => 90], '23:30', false],
    'plage 06:00–00:00, 00:15' => [['debut' => '06:00', 'fin' => '00:00', 'historique_jours' => 90], '00:15', true],
    'plage de nuit 20:00–08:00, 03:00' => [['debut' => '20:00', 'fin' => '08:00', 'historique_jours' => 90], '03:00', false],
    'plage de nuit 20:00–08:00, 12:00' => [['debut' => '20:00', 'fin' => '08:00', 'historique_jours' => 90], '12:00', true],
    'début égal à la fin : toute la journée' => [['debut' => '00:00', 'fin' => '00:00', 'historique_jours' => 90], '03:00', false],
    'sans paramètres : 06:00–22:00 de la configuration' => [[], '23:30', true],
]);

it('still checks the IP when the whole day is allowed', function () {
    RegleAlerte::where('code', 'connexion_inhabituelle')->update(['parametres' => json_encode(['debut' => '07:00', 'fin' => '07:00', 'historique_jours' => 90])]);
    $user = userWithRole(Role::Praticien);
    ($this->connexionPassee)($user, 10, '10.0.0.1');
    ($this->seConnecter)($user, '03:00', '198.51.100.20');

    expect(($this->analyser)())->toBe(1)
        ->and(Alerte::sole()->details)->toMatchArray(['motifs' => ['ip']]);
});

it('raises an unusual login alert from an IP unseen for 90 days', function () {
    $user = userWithRole(Role::Administratif);
    ($this->connexionPassee)($user, 30, '10.0.0.1');
    ($this->seConnecter)($user, '10:00', '198.51.100.20');

    expect(($this->analyser)())->toBe(1);

    expect(Alerte::sole()->details)->toMatchArray(['motifs' => ['ip']])
        ->and(Alerte::sole()->ip)->toBe('198.51.100.20');
});

it('accepts a known IP, even from an old login within 90 days', function () {
    $user = userWithRole(Role::Dsi);
    ($this->connexionPassee)($user, 89, '10.0.0.1');
    ($this->seConnecter)($user, '10:00', '10.0.0.1');

    expect(($this->analyser)())->toBe(0);
});

it('raises an alert when the only known login from that IP is older than 90 days', function () {
    $user = userWithRole(Role::Praticien);
    ($this->connexionPassee)($user, 100, '10.0.0.1');
    ($this->seConnecter)($user, '10:00', '10.0.0.1');

    expect(($this->analyser)())->toBe(1)
        ->and(Alerte::sole()->details)->toMatchArray(['motifs' => ['ip']]);
});

it('gives both reasons in a single alert', function () {
    $user = userWithRole(Role::Praticien);
    ($this->connexionPassee)($user, 10, '10.0.0.1');
    ($this->seConnecter)($user, '23:30', '198.51.100.20');

    expect(($this->analyser)())->toBe(1)
        ->and(Alerte::sole()->details['motifs'])->toBe(['heure', 'ip']);
});

it('does not judge the IP of a first ever login, only its time', function () {
    $nouveau = userWithRole(Role::Praticien);
    ($this->seConnecter)($nouveau, '10:00', '198.51.100.20');
    expect(($this->analyser)())->toBe(0);

    $nocturne = userWithRole(Role::Praticien);
    ($this->seConnecter)($nocturne, '23:30', '198.51.100.21');
    expect(($this->analyser)())->toBe(1)
        ->and(Alerte::sole()->details)->toMatchArray(['motifs' => ['heure']]);
});

it('never raises an unusual login alert for patients', function () {
    $patient = userWithRole(Role::Patient);
    ($this->connexionPassee)($patient, 10, '10.0.0.1');
    ($this->seConnecter)($patient, '23:30', '198.51.100.20');

    expect(($this->analyser)())->toBe(0);
});

it('ignores logins older than the last hour', function () {
    $user = userWithRole(Role::Praticien);
    ($this->connexionPassee)($user, 10, '10.0.0.1');
    ($this->seConnecter)($user, '23:30', '198.51.100.20');
    $this->travelTo(CarbonImmutable::parse('2026-10-15 23:30:00', 'Africa/Tunis')->addMinutes(61));

    expect(($this->analyser)())->toBe(0);
});

it('does not raise the same alert twice in the same window', function () {
    Notification::fake();
    $dsi = userWithRole(Role::Dsi);
    $praticien = userWithRole(Role::Praticien);
    ($this->consulter)(21, $praticien);

    expect(($this->analyser)())->toBe(1);
    $this->travelTo($this->maintenant->addMinute());
    expect(($this->analyser)())->toBe(0)
        ->and(Alerte::count())->toBe(1)
        ->and(AuditLog::where('action', 'alert.raised')->count())->toBe(1);

    Notification::assertSentToTimes($dsi, AlerteSecurite::class, 1);
});

it('records each alert in the journal with identifiers only', function () {
    $praticien = userWithRole(Role::Praticien);
    ($this->consulter)(21, $praticien);

    ($this->analyser)();

    $alerte = Alerte::sole();
    $ligne = AuditLog::where('action', 'alert.raised')->sole();
    expect($ligne->subject_id)->toBe((string) $alerte->id)
        ->and($ligne->context)->toMatchArray(['regle' => 'rafale_dossiers', 'user_id' => $praticien->id]);
});

it('skips a disabled rule', function () {
    $praticien = userWithRole(Role::Praticien);
    ($this->consulter)(21, $praticien);
    ($this->echouer)(12, '203.0.113.7');
    RegleAlerte::query()->update(['active' => false]);

    expect(($this->analyser)())->toBe(0)
        ->and(Alerte::count())->toBe(0);
});

it('emails every active DSI without medical data', function () {
    Notification::fake();
    $actif = userWithRole(Role::Dsi);
    $autreActif = userWithRole(Role::Dsi);
    $desactive = userWithRole(Role::Dsi, ['status' => UserStatus::Disabled]);
    $praticien = userWithRole(Role::Praticien);
    // Noms fixes : un nom tiré au hasard peut se retrouver dans le nom ou l'email d'un compte cité par l'email.
    $patients = Patient::factory()->count(21)
        ->sequence(fn (Sequence $s) => ['first_name' => 'Zéphyrine', 'last_name' => 'Quarantotto'.chr(65 + $s->index)])->create();
    foreach ($patients as $patient) {
        AuditLog::factory()->dossierConsulte($patient, $praticien)->create(['created_at' => $this->maintenant->subMinutes(2)->utc()]);
    }

    ($this->analyser)();

    Notification::assertSentTo([$actif, $autreActif], AlerteSecurite::class);
    Notification::assertNotSentTo([$desactive, $praticien], AlerteSecurite::class);

    $notification = Notification::sent($actif, AlerteSecurite::class)->sole();
    $mail = $notification->toMail($actif);
    $rendu = $mail->subject.' '.$mail->render();

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($mail->subject)->toBe('Alerte de sécurité MedLink : Consultations de dossiers en rafale')
        ->and($rendu)->toContain('Ce message ne contient aucune donnée médicale.')
        ->and($rendu)->toContain($praticien->email)
        ->and($rendu)->toContain('/dsi/alertes');

    foreach ($patients as $patient) {
        expect($rendu)->not->toContain($patient->record_number)
            ->not->toContain($patient->last_name)
            ->not->toContain($patient->first_name);
    }
});

it('sends nothing when no alert is raised', function () {
    Notification::fake();
    userWithRole(Role::Dsi);

    expect(($this->analyser)())->toBe(0);
    Notification::assertNothingSent();
});

it('runs from the artisan command', function () {
    $praticien = userWithRole(Role::Praticien);
    ($this->consulter)(21, $praticien);

    $this->artisan('alertes:analyser')->expectsOutputToContain('1 alerte')->assertSuccessful();
    expect(Alerte::count())->toBe(1);
});

it('is scheduled every five minutes without overlapping', function () {
    /** @var Event|null $event */
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event) => str_contains((string) $event->command, 'alertes:analyser'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe(10);
});
