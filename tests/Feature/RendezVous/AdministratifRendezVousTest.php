<?php

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\AuditLog;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Patient;
use App\Models\RendezVous;
use App\Notifications\RendezVous\AlerteAnnulation;
use App\Notifications\RendezVous\RendezVousAnnule;
use App\Notifications\RendezVous\RendezVousConfirme;
use App\Notifications\RendezVous\RendezVousDeplace;
use App\Notifications\RendezVous\RendezVousParLeStandard;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-12 08:00', 'Africa/Tunis')); // lundi
    $this->admin = userWithRole(Role::Administratif);
    $this->medecin = praticienWithFiche(['Tunis']);
    $this->fiche = $this->medecin->praticien;
    $this->tunis = Clinique::where('nom', 'Tunis')->sole();
    foreach ([1, 2] as $jour) {
        Disponibilite::create([
            'praticien_id' => $this->fiche->id, 'clinique_id' => $this->tunis->id,
            'jour_semaine' => $jour, 'debut_minutes' => 480, 'fin_minutes' => 600,
        ]);
    }
    // Dossier créé en clinique, sans compte en ligne.
    $this->patient = Patient::factory()->create([
        'record_number' => 'ML-000102', 'user_id' => null,
        'first_name' => 'Karim', 'last_name' => 'Jebali', 'phone' => '+216 20 000 000',
    ]);
    $this->reservation = fn (string $debut, array $extra = []) => $this->actingAs($this->admin)
        ->post(route('administratif.rendez-vous.store', $this->patient), [
            'praticien_id' => $this->fiche->id, 'clinique_id' => $this->tunis->id, 'debut' => $debut, ...$extra,
        ]);
    $this->rdv = fn (string $debut, array $attributs = []) => RendezVous::factory()->create([
        'patient_id' => $this->patient->id, 'praticien_id' => $this->fiche->id, 'clinique_id' => $this->tunis->id,
        'debut' => CarbonImmutable::parse($debut, 'Africa/Tunis'),
        'fin' => CarbonImmutable::parse($debut, 'Africa/Tunis')->addMinutes(20),
        ...$attributs,
    ]);
});

it('finds a record by its exact number only', function () {
    $this->actingAs($this->admin)
        ->get(route('administratif.rendez-vous.index', ['dossier' => ' ml-000102 ']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('administratif/rendez-vous/index')
            ->where('introuvable', false)
            ->where('patient.dossier', 'ML-000102')
            ->where('patient.nom', 'Karim Jebali')
            ->where('patient.telephone', '+216 20 000 000')
            ->where('patient.compte', false));

    expect(AuditLog::where('action', 'rendez_vous.record_viewed')->sole()->context['record_number'])->toBe('ML-000102');

    $this->actingAs($this->admin)
        ->get(route('administratif.rendez-vous.index', ['dossier' => 'ML-00010']))
        ->assertInertia(fn (Assert $page) => $page->where('introuvable', true)->where('patient', null));
});

it('books for a record without account and alerts the practitioner in the portal', function () {
    Notification::fake();

    ($this->reservation)('2026-10-13T09:00:00+01:00', ['motif' => 'Fièvre'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('administratif.rendez-vous.index', ['dossier' => 'ML-000102']));

    $rdv = RendezVous::sole();
    expect($rdv->motif)->toBeNull()
        ->and($rdv->reserve_par_user_id)->toBe($this->admin->id)
        ->and(AuditLog::where('action', 'rendez_vous.created')->sole()->context['role'])->toBe('administratif');
    Notification::assertSentTo($this->medecin, RendezVousParLeStandard::class);
    Notification::assertSentTimes(RendezVousConfirme::class, 0);
});

it('books within the hour, which a patient cannot do online', function () {
    ($this->reservation)('2026-10-12T08:20:00+01:00')->assertSessionHasNoErrors();

    expect(RendezVous::count())->toBe(1);
});

it('applies the same refusals as for a patient', function () {
    ($this->reservation)('2026-10-13T09:07:00+01:00')
        ->assertSessionHasErrors(['debut' => 'Ce créneau n’est plus disponible. Choisissez-en un autre.']);

    foreach (range(1, 5) as $semaine) {
        ($this->rdv)('2026-10-13 08:00', [
            'debut' => CarbonImmutable::parse('2026-10-13 08:00', 'Africa/Tunis')->addWeeks($semaine),
            'fin' => CarbonImmutable::parse('2026-10-13 08:20', 'Africa/Tunis')->addWeeks($semaine),
        ]);
    }

    ($this->reservation)('2026-10-13T09:00:00+01:00')
        ->assertSessionHasErrors(['debut' => 'Ce patient a déjà 5 rendez-vous à venir.']);
});

it('cancels within 24 hours and alerts the practitioner in the portal only', function () {
    Notification::fake();
    $compte = userWithRole(Role::Patient);
    $this->patient->update(['user_id' => $compte->id]);
    $rdv = ($this->rdv)('2026-10-12 09:00');

    $this->actingAs($this->admin)
        ->delete(route('administratif.rendez-vous.destroy', $rdv))
        ->assertRedirect(route('administratif.rendez-vous.index', ['dossier' => 'ML-000102']));

    expect($rdv->fresh()->statut)->toBe(StatutRendezVous::Annule)
        ->and($rdv->fresh()->annule_par)->toBe(Role::Administratif)
        ->and(AuditLog::where('action', 'rendez_vous.cancelled')->sole()->context['role'])->toBe('administratif');
    Notification::assertSentTo($this->medecin, AlerteAnnulation::class, fn (AlerteAnnulation $n) => $n->via($this->medecin) === ['database']);
    Notification::assertSentTo($compte, RendezVousAnnule::class, fn (RendezVousAnnule $n) => $n->propositions === []);
});

it('moves an appointment due within 24 hours and tells the patient', function () {
    Notification::fake();
    $compte = userWithRole(Role::Patient);
    $this->patient->update(['user_id' => $compte->id]);
    $rdv = ($this->rdv)('2026-10-12 09:00');

    $this->actingAs($this->admin)
        ->post(route('administratif.rendez-vous.move', $rdv), ['clinique_id' => $this->tunis->id, 'debut' => '2026-10-13T09:40:00+01:00'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('administratif.rendez-vous.index', ['dossier' => 'ML-000102']));

    expect($rdv->fresh()->annule_par)->toBe(Role::Administratif)
        ->and(RendezVous::where('remplace_id', $rdv->id)->sole()->debut->equalTo(CarbonImmutable::parse('2026-10-13 09:40', 'Africa/Tunis')))->toBeTrue();
    Notification::assertSentTo($compte, RendezVousDeplace::class);
});

it('never sends the reason to the browser', function () {
    ($this->rdv)('2026-10-13 09:00', ['motif' => 'Douleurs abdominales']);

    $reponse = $this->actingAs($this->admin)
        ->get(route('administratif.rendez-vous.index', ['dossier' => 'ML-000102']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('patient.rendezVous', 1)
            ->where('patient.rendezVous.0.modifiable', true)
            ->missing('patient.rendezVous.0.motif'));

    expect($reponse->getContent())->not->toContain('Douleurs');
});

it('shows the slot search for a record, and only its own appointments to move', function () {
    $this->actingAs($this->admin)
        ->get(route('administratif.rendez-vous.create', $this->patient))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('administratif/rendez-vous/nouveau')
            ->where('patient.dossier', 'ML-000102')
            ->where('jours', fn ($jours) => collect($jours)->flatMap(fn ($jour) => $jour['creneaux'])->isNotEmpty()));

    $autre = RendezVous::factory()->create();

    $this->actingAs($this->admin)
        ->get(route('administratif.rendez-vous.create', ['patient' => $this->patient, 'remplace' => $autre->id]))
        ->assertNotFound();
});

it('logs every opening of a record by its id, not only the number search', function () {
    $this->actingAs($this->admin)
        ->get(route('administratif.rendez-vous.create', $this->patient))
        ->assertOk();

    $trace = AuditLog::where('action', 'rendez_vous.record_viewed')->sole();
    expect((int) $trace->subject_id)->toBe($this->patient->id)
        ->and($trace->context['record_number'])->toBe('ML-000102');
});

it('is reserved to the front desk', function (Role $role) {
    $user = $role === Role::Praticien ? $this->medecin : userWithRole($role);

    $this->actingAs($user)->get(route('administratif.rendez-vous.index'))->assertForbidden();
    $this->actingAs($user)->post(route('administratif.rendez-vous.store', $this->patient), [])->assertForbidden();
})->with([Role::Patient, Role::Praticien, Role::Dsi]);
