<?php

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\AuditLog;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Patient;
use App\Models\RendezVous;
use App\Notifications\RendezVous\RendezVousAnnule;
use App\Notifications\RendezVous\RendezVousDeplace;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-12 08:00', 'Africa/Tunis')); // lundi
    $this->medecin = praticienWithFiche(['Tunis']);
    $this->fiche = $this->medecin->praticien;
    $this->tunis = Clinique::where('nom', 'Tunis')->sole();
    Disponibilite::create([
        'praticien_id' => $this->fiche->id, 'clinique_id' => $this->tunis->id,
        'jour_semaine' => 1, 'debut_minutes' => 480, 'fin_minutes' => 600,
    ]);
    Disponibilite::create([
        'praticien_id' => $this->fiche->id, 'clinique_id' => $this->tunis->id,
        'jour_semaine' => 2, 'debut_minutes' => 480, 'fin_minutes' => 600,
    ]);
    $this->compte = userWithRole(Role::Patient);
    $this->patient = Patient::factory()->create(['user_id' => $this->compte->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi']);
    $debut = CarbonImmutable::parse('2026-10-13 09:00', 'Africa/Tunis');
    $this->rdv = RendezVous::factory()->create([
        'patient_id' => $this->patient->id, 'praticien_id' => $this->fiche->id, 'clinique_id' => $this->tunis->id,
        'debut' => $debut, 'fin' => $debut->addMinutes(20), 'motif' => 'Douleurs abdominales',
    ]);
});

it('shows the appointment detail with the reason and free slots to move it', function () {
    $this->actingAs($this->medecin)
        ->get(route('praticien.rendez-vous.show', $this->rdv))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('praticien/rendez-vous/show')
            ->where('rendezVous.patientNom', 'Amel Trabelsi')
            ->where('rendezVous.motif', 'Douleurs abdominales')
            ->where('rendezVous.modifiable', true)
            ->where('rendezVous.nonHonorable', false)
            ->where('filtres.praticien', $this->fiche->id)
            ->where('jours', fn ($jours) => collect($jours)->flatMap(fn ($jour) => $jour['creneaux'])->isNotEmpty()));
});

it('forbids access to another practitioner appointment and logs it', function () {
    $autre = RendezVous::factory()->create();

    $this->actingAs($this->medecin)->get(route('praticien.rendez-vous.show', $autre))->assertForbidden();
    $this->actingAs($this->medecin)->delete(route('praticien.rendez-vous.destroy', $autre))->assertForbidden();

    expect($autre->fresh()->statut)->toBe(StatutRendezVous::Confirme)
        ->and(AuditLog::where('action', 'access.denied')->count())->toBeGreaterThanOrEqual(2);
});

it('cancels within 24 hours and proposes three slots to the patient without naming the practitioner', function () {
    Notification::fake();

    $this->actingAs($this->medecin)
        ->delete(route('praticien.rendez-vous.destroy', $this->rdv))
        ->assertRedirect(route('praticien.agenda'));

    expect($this->rdv->fresh()->annule_par)->toBe(Role::Praticien)
        ->and(AuditLog::where('action', 'rendez_vous.cancelled')->sole()->context['role'])->toBe('praticien');

    Notification::assertSentTo($this->compte, RendezVousAnnule::class, function (RendezVousAnnule $notification) {
        $html = (string) $notification->toMail($this->compte)->render();

        return count($notification->propositions) === 3
            && ! in_array(true, array_map(fn ($p) => str_contains($p, '09:00') && str_contains($p, 'mardi 13'), $notification->propositions), true)
            && str_contains($html, $notification->propositions[0])
            && ! str_contains($html, e($this->medecin->name))
            && ! str_contains($html, 'Douleurs');
    });
});

it('moves an appointment and tells the patient', function () {
    Notification::fake();

    $this->actingAs($this->medecin)
        ->post(route('praticien.rendez-vous.move', $this->rdv), [
            'clinique_id' => $this->tunis->id,
            'debut' => '2026-10-13T09:40:00+01:00',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $nouveau = RendezVous::where('remplace_id', $this->rdv->id)->sole();
    expect($nouveau->motif)->toBe('Douleurs abdominales')
        ->and($this->rdv->fresh()->annule_par)->toBe(Role::Praticien)
        ->and(AuditLog::where('action', 'rendez_vous.moved')->sole()->context['role'])->toBe('praticien');
    Notification::assertSentTo($this->compte, RendezVousDeplace::class);
});

/** Le praticien consulte aussi à Sfax le mercredi : un créneau libre existe dans une autre clinique. */
function consulteAussiASfax(object $test): Clinique
{
    $sfax = Clinique::firstOrCreate(['nom' => 'Sfax'], ['ville' => 'Sfax', 'couleur' => '#B5651D']);
    $test->fiche->cliniques()->attach($sfax->id);
    Disponibilite::create([
        'praticien_id' => $test->fiche->id, 'clinique_id' => $sfax->id,
        'jour_semaine' => 3, 'debut_minutes' => 480, 'fin_minutes' => 600,
    ]);

    return $sfax;
}

it('keeps a moved appointment in the clinic the patient chose', function () {
    $sfax = consulteAussiASfax($this);

    $this->actingAs($this->medecin)
        ->post(route('praticien.rendez-vous.move', $this->rdv), [
            'clinique_id' => $sfax->id,
            'debut' => '2026-10-14T08:00:00+01:00',
        ])
        ->assertSessionHasErrors('debut');

    expect(RendezVous::where('remplace_id', $this->rdv->id)->exists())->toBeFalse()
        ->and($this->rdv->fresh()->statut)->toBe(StatutRendezVous::Confirme);
});

it('offers only slots of the appointment clinic when moving', function () {
    consulteAussiASfax($this);

    $this->actingAs($this->medecin)
        ->get(route('praticien.rendez-vous.show', $this->rdv))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filtres.clinique', $this->tunis->id)
            ->where('jours', fn ($jours) => collect($jours)->flatMap(fn ($jour) => $jour['creneaux'])
                ->every(fn ($creneau) => $creneau['cliniqueId'] === $this->tunis->id)));
});

it('never marks a future appointment as no-show', function () {
    $this->actingAs($this->medecin)
        ->post(route('praticien.rendez-vous.no-show', $this->rdv))
        ->assertForbidden();

    expect($this->rdv->fresh()->statut)->toBe(StatutRendezVous::Confirme);
});

it('marks a past appointment as no-show', function () {
    // Nouvelle heure avant toute requête : avancer l'horloge en cours de session la ferait expirer (SEC-05).
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-13 09:30', 'Africa/Tunis'));

    $this->actingAs($this->medecin)
        ->post(route('praticien.rendez-vous.no-show', $this->rdv))
        ->assertRedirect();

    expect($this->rdv->fresh()->statut)->toBe(StatutRendezVous::NonHonore)
        ->and(AuditLog::where('action', 'rendez_vous.no_show')->sole()->context['role'])->toBe('praticien');
});

it('is reserved to practitioners', function () {
    $this->actingAs($this->compte)->get(route('praticien.rendez-vous.show', $this->rdv))->assertForbidden();
});
