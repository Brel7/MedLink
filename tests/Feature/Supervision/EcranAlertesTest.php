<?php

use App\Administration\ReauthentificationTotp;
use App\Alertes\AnalyseurAlertes;
use App\Enums\Role;
use App\Models\Alerte;
use App\Models\AuditLog;
use App\Models\RegleAlerte;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

/** DSI-03 : écran des alertes, traitement avec note et seuils modifiables après ré-authentification TOTP. */
beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->dsi = userWithRole(Role::Dsi);
    $this->confirme = [ReauthentificationTotp::SESSION => now()->getTimestamp()];
    $this->alerte = fn (array $attributs = []) => Alerte::create([
        'regle_code' => 'rafale_dossiers',
        'user_id' => null,
        'cible' => 'user:'.uniqid(),
        'fenetre_debut' => now()->utc(),
        'details' => ['dossiers_distincts' => 25, 'seuil' => 20, 'fenetre_minutes' => 10],
        'detectee_le' => now()->utc(),
        ...$attributs,
    ]);
    $this->regle = fn (string $code) => RegleAlerte::where('code', $code)->sole();
    // Saisie complète de la règle de connexion inhabituelle, aux valeurs initiales.
    $this->plage = ['active' => 1, 'debut' => '06:00', 'fin' => '22:00', 'historique_jours' => 90];
});

it('lists alerts, unresolved first', function () {
    $ancienne = ($this->alerte)(['detectee_le' => CarbonImmutable::now()->subHours(3)->utc()]);
    $traitee = ($this->alerte)(['detectee_le' => CarbonImmutable::now()->utc(), 'traitee_le' => CarbonImmutable::now()->utc(), 'traitee_par_user_id' => $this->dsi->id, 'note' => 'Faux positif']);
    $recente = ($this->alerte)(['detectee_le' => CarbonImmutable::now()->subHour()->utc()]);

    $this->actingAs($this->dsi)->get(route('dsi.alertes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dsi/alertes/index')
            ->where('alertes.data.0.id', $recente->id)
            ->where('alertes.data.1.id', $ancienne->id)
            ->where('alertes.data.2.id', $traitee->id)
            ->where('alertes.data.2.traitee', true)
            ->where('alertes.data.2.note', 'Faux positif')
            ->where('alertes.data.0.regleLibelle', 'Consultations de dossiers en rafale')
            ->has('regles', 3));
});

it('filters on the alerts to handle', function () {
    $ouverte = ($this->alerte)();
    ($this->alerte)(['traitee_le' => now()->utc(), 'traitee_par_user_id' => $this->dsi->id]);

    $this->actingAs($this->dsi)->get(route('dsi.alertes.index', ['a_traiter' => 1]))
        ->assertInertia(fn (Assert $page) => $page->has('alertes.data', 1)->where('alertes.data.0.id', $ouverte->id)->where('filtres.aTraiter', true));
});

it('resolves an alert with a note, logged', function () {
    $alerte = ($this->alerte)();

    $this->actingAs($this->dsi)->post(route('dsi.alertes.resolve', $alerte), ['note' => 'Vérifié avec le praticien'])->assertRedirect();

    $alerte->refresh();
    expect($alerte->traitee_le)->not->toBeNull()
        ->and($alerte->traitee_par_user_id)->toBe($this->dsi->id)
        ->and($alerte->note)->toBe('Vérifié avec le praticien');

    $ligne = AuditLog::where('action', 'alert.resolved')->sole();
    expect($ligne->subject_id)->toBe((string) $alerte->id)
        ->and($ligne->user_id)->toBe($this->dsi->id)
        ->and($ligne->context)->toMatchArray(['alerte_id' => $alerte->id, 'regle' => 'rafale_dossiers', 'avec_note' => true]);
});

it('resolves an alert without a note', function () {
    $alerte = ($this->alerte)();

    $this->actingAs($this->dsi)->post(route('dsi.alertes.resolve', $alerte))->assertRedirect();

    expect($alerte->refresh()->traitee_le)->not->toBeNull()->and($alerte->note)->toBeNull();
});

it('refuses to resolve twice', function () {
    $alerte = ($this->alerte)();

    $this->actingAs($this->dsi)->post(route('dsi.alertes.resolve', $alerte), ['note' => 'Première note'])->assertRedirect();
    $this->actingAs($this->dsi)->post(route('dsi.alertes.resolve', $alerte), ['note' => 'Seconde note'])->assertForbidden();

    expect($alerte->refresh()->note)->toBe('Première note')
        ->and(AuditLog::where('action', 'alert.resolved')->count())->toBe(1);
});

it('refuses a forged or too long note', function (mixed $note) {
    $alerte = ($this->alerte)();

    $this->actingAs($this->dsi)->post(route('dsi.alertes.resolve', $alerte), ['note' => $note])->assertSessionHasErrors('note');

    expect($alerte->refresh()->traitee_le)->toBeNull();
})->with([
    'trop longue' => [str_repeat('a', 501)],
    'tableau' => [['a']],
]);

it('updates a threshold after reauth, logging old and new values', function () {
    $regle = ($this->regle)('rafale_dossiers');

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), ['seuil' => 30, 'fenetre_minutes' => 15, 'active' => 1])
        ->assertRedirect();

    $regle->refresh();
    expect($regle->seuil)->toBe(30)
        ->and($regle->fenetre_minutes)->toBe(15)
        ->and($regle->active)->toBeTrue()
        ->and($regle->updated_by_user_id)->toBe($this->dsi->id);

    $ligne = AuditLog::where('action', 'alert_rule.updated')->sole();
    expect($ligne->user_id)->toBe($this->dsi->id)
        ->and($ligne->subject_id)->toBe((string) $regle->id)
        ->and($ligne->context['regle'])->toBe('rafale_dossiers')
        ->and($ligne->context['changes'])->toBe(['seuil' => [20, 30], 'fenetre_minutes' => [10, 15]]);
});

it('disables and enables a rule, logging the change', function () {
    $regle = ($this->regle)('echecs_connexion');

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), ['seuil' => 10, 'fenetre_minutes' => 15, 'active' => 0])->assertRedirect();

    expect($regle->refresh()->active)->toBeFalse()
        ->and(AuditLog::where('action', 'alert_rule.updated')->sole()->context['changes'])->toBe(['active' => [true, false]]);
});

it('refuses a threshold or a window for the unusual login rule', function () {
    $regle = ($this->regle)('connexion_inhabituelle');

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), [...$this->plage, 'seuil' => 5, 'fenetre_minutes' => 5])
        ->assertSessionHasErrors(['seuil', 'fenetre_minutes']);

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), [...$this->plage, 'active' => 0])->assertRedirect();

    expect($regle->refresh()->active)->toBeFalse()->and($regle->seuil)->toBeNull();
});

it('refuses hours or history on a threshold rule', function () {
    $regle = ($this->regle)('rafale_dossiers');

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), ['seuil' => 20, 'fenetre_minutes' => 10, 'active' => 1, 'debut' => '07:00', 'fin' => '20:00', 'historique_jours' => 30])
        ->assertSessionHasErrors(['debut', 'fin', 'historique_jours']);

    expect($regle->refresh()->parametres)->toBe([]);
});

it('sets the hours and history of the unusual login rule after reauth, logging each change', function () {
    $regle = ($this->regle)('connexion_inhabituelle');

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), ['active' => 1, 'debut' => '06:00', 'fin' => '00:00', 'historique_jours' => 30])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $regle->refresh();
    expect($regle->parametres)->toMatchArray(['debut' => '06:00', 'fin' => '00:00', 'historique_jours' => 30])
        ->and($regle->active)->toBeTrue()
        ->and($regle->updated_by_user_id)->toBe($this->dsi->id);

    $ligne = AuditLog::where('action', 'alert_rule.updated')->sole();
    expect($ligne->user_id)->toBe($this->dsi->id)
        ->and($ligne->subject_id)->toBe((string) $regle->id)
        ->and($ligne->context['regle'])->toBe('connexion_inhabituelle')
        ->and($ligne->context['changes'])->toBe(['fin' => ['22:00', '00:00'], 'historique_jours' => [90, 30]]);

    $this->actingAs($this->dsi)->get(route('dsi.alertes.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('regles.0.code', 'rafale_dossiers')->where('regles.0.debut', null)
            ->where('regles.2.code', 'connexion_inhabituelle')
            ->where('regles.2.debut', '06:00')->where('regles.2.fin', '00:00')->where('regles.2.historiqueJours', 30));
});

it('does not log an unusual login rule update that changes nothing', function () {
    $regle = ($this->regle)('connexion_inhabituelle');

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), $this->plage)->assertSessionHasNoErrors();

    expect(AuditLog::where('action', 'alert_rule.updated')->count())->toBe(0)
        ->and($regle->refresh()->updated_by_user_id)->toBeNull();
});

it('asks for the code before changing the hours', function () {
    $regle = ($this->regle)('connexion_inhabituelle');

    $this->actingAs($this->dsi)
        ->patch(route('dsi.alertes.rules.update', $regle), [...$this->plage, 'debut' => '00:00'])
        ->assertRedirect(route('dsi.reauth.show'));

    expect($regle->refresh()->parametres['debut'])->toBe('06:00');
});

it('rejects invalid hours or history', function (array $saisie, string $champ) {
    $regle = ($this->regle)('connexion_inhabituelle');

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), [...$this->plage, ...$saisie])
        ->assertSessionHasErrors($champ);

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->patchJson(route('dsi.alertes.rules.update', $regle), [...$this->plage, ...$saisie])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($champ);

    expect($regle->refresh()->parametres)->toMatchArray(['debut' => '06:00', 'fin' => '22:00', 'historique_jours' => 90])
        ->and(AuditLog::where('action', 'alert_rule.updated')->count())->toBe(0);
})->with([
    'début sans zéro' => [['debut' => '6:00'], 'debut'],
    'début 24:00' => [['debut' => '24:00'], 'debut'],
    'début minutes 60' => [['debut' => '05:60'], 'debut'],
    'début avec secondes' => [['debut' => '06:00:00'], 'debut'],
    'début texte' => [['debut' => 'midi'], 'debut'],
    'début tableau' => [['debut' => ['06:00']], 'debut'],
    'début absent' => [['debut' => null], 'debut'],
    'fin texte' => [['fin' => '22h'], 'fin'],
    'fin tableau' => [['fin' => ['22:00']], 'fin'],
    'historique nul' => [['historique_jours' => 0], 'historique_jours'],
    'historique trop long' => [['historique_jours' => 366], 'historique_jours'],
    'historique décimal' => [['historique_jours' => 2.5], 'historique_jours'],
    'historique texte' => [['historique_jours' => 'trois mois'], 'historique_jours'],
    'historique tableau' => [['historique_jours' => [30]], 'historique_jours'],
    'historique absent' => [['historique_jours' => null], 'historique_jours'],
]);

it('accepts the limits of the history', function (int $jours) {
    $regle = ($this->regle)('connexion_inhabituelle');

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), [...$this->plage, 'historique_jours' => $jours])
        ->assertSessionHasNoErrors();

    expect($regle->refresh()->parametres['historique_jours'])->toBe($jours);
})->with([1, 365]);

it('applies the new hours and history to the detection', function () {
    $regle = ($this->regle)('connexion_inhabituelle');
    $praticien = userWithRole(Role::Praticien);
    $nuit = CarbonImmutable::parse('2026-10-15 23:30:00', 'Africa/Tunis');
    // Dernière connexion depuis la même adresse il y a 45 jours : connue sur 90 jours, inconnue sur 30.
    AuditLog::factory()->par($praticien)->create(['action' => 'auth.login', 'ip' => '10.0.0.1', 'created_at' => $nuit->subDays(45)->utc()]);
    AuditLog::factory()->par($praticien)->create(['action' => 'auth.login', 'ip' => '10.0.0.1', 'created_at' => $nuit->utc()]);
    Notification::fake();
    $this->travelTo($nuit->addMinute());
    $confirme = [ReauthentificationTotp::SESSION => now()->getTimestamp()];

    $this->actingAs($this->dsi)->withSession($confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), ['active' => 1, 'debut' => '06:00', 'fin' => '00:00', 'historique_jours' => 90])
        ->assertSessionHasNoErrors();

    // 23:30 est dans la plage 06:00–00:00 et l'adresse est connue : rien.
    expect(app(AnalyseurAlertes::class)->analyser(CarbonImmutable::now()))->toBe(0);

    $this->actingAs($this->dsi)->withSession($confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), ['active' => 1, 'debut' => '06:00', 'fin' => '00:00', 'historique_jours' => 30])
        ->assertSessionHasNoErrors();

    // Historique réduit à 30 jours : l'adresse n'y figure plus, seule l'adresse est en cause.
    expect(app(AnalyseurAlertes::class)->analyser(CarbonImmutable::now()))->toBe(1)
        ->and(Alerte::sole()->details)->toMatchArray(['motifs' => ['ip'], 'historique_jours' => 30]);
});

it('does not log a rule update that changes nothing', function () {
    $regle = ($this->regle)('rafale_dossiers');

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), ['seuil' => 20, 'fenetre_minutes' => 10, 'active' => 1])->assertRedirect();

    expect(AuditLog::where('action', 'alert_rule.updated')->count())->toBe(0)
        ->and($regle->refresh()->updated_by_user_id)->toBeNull();
});

it('asks for the code before changing a threshold', function () {
    $regle = ($this->regle)('rafale_dossiers');

    $this->actingAs($this->dsi)
        ->patch(route('dsi.alertes.rules.update', $regle), ['seuil' => 99, 'fenetre_minutes' => 10, 'active' => 1])
        ->assertRedirect(route('dsi.reauth.show'));

    expect($regle->refresh()->seuil)->toBe(20)
        ->and(AuditLog::where('action', 'alert_rule.updated')->count())->toBe(0);
});

it('rejects out of range thresholds', function (array $saisie) {
    $regle = ($this->regle)('rafale_dossiers');

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), ['seuil' => 20, 'fenetre_minutes' => 10, 'active' => 1, ...$saisie])
        ->assertSessionHasErrors(array_key_first($saisie));

    expect($regle->refresh()->seuil)->toBe(20)->and($regle->fenetre_minutes)->toBe(10);
})->with([
    'seuil nul' => [['seuil' => 0]],
    'seuil trop grand' => [['seuil' => 1001]],
    'seuil texte' => [['seuil' => 'beaucoup']],
    'seuil décimal' => [['seuil' => 2.5]],
    'seuil tableau' => [['seuil' => [5]]],
    'fenêtre nulle' => [['fenetre_minutes' => 0]],
    'fenêtre trop longue' => [['fenetre_minutes' => 1441]],
    'activation inconnue' => [['active' => 'peut-être']],
]);

it('accepts the limits of the ranges', function (int $seuil, int $fenetre) {
    $regle = ($this->regle)('rafale_dossiers');

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), ['seuil' => $seuil, 'fenetre_minutes' => $fenetre, 'active' => 1])
        ->assertSessionHasNoErrors();

    expect($regle->refresh()->seuil)->toBe($seuil)->and($regle->fenetre_minutes)->toBe($fenetre);
})->with([[1, 1], [1000, 1440]]);

it('forbids the screen to every other role', function (Role $role) {
    $alerte = ($this->alerte)();
    $regle = ($this->regle)('rafale_dossiers');
    $autre = userWithRole($role);

    $this->actingAs($autre)->get(route('dsi.alertes.index'))->assertForbidden();
    $this->actingAs($autre)->post(route('dsi.alertes.resolve', $alerte))->assertForbidden();
    $this->actingAs($autre)->withSession($this->confirme)
        ->patch(route('dsi.alertes.rules.update', $regle), ['seuil' => 99, 'fenetre_minutes' => 10, 'active' => 1])->assertForbidden();

    expect($alerte->refresh()->traitee_le)->toBeNull()->and($regle->refresh()->seuil)->toBe(20);
})->with([Role::Administratif, Role::Praticien, Role::Patient]);

it('answers 404 for an unknown or malformed alert', function () {
    $this->actingAs($this->dsi)->post('/dsi/alertes/99999/traiter')->assertNotFound();
    $this->actingAs($this->dsi)->post('/dsi/alertes/abc/traiter')->assertNotFound();
});

it('serves the screen at the address the alert emails link to', function () {
    expect(route('dsi.alertes.index', absolute: false))->toBe('/dsi/alertes');
});
