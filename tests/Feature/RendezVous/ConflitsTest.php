<?php

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Events\DisponibilitesModifiees;
use App\Models\Absence;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Patient;
use App\Models\RendezVous;
use App\Notifications\RendezVous\ConflitDisponibilites;
use App\RendezVous\ConflictDetector;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-12 08:00', 'Africa/Tunis')); // lundi
    $this->admin = userWithRole(Role::Administratif);
    $this->medecin = praticienWithFiche(['Tunis', 'Sousse']);
    $this->fiche = $this->medecin->praticien;
    $this->tunis = Clinique::where('nom', 'Tunis')->sole();
    $this->sousse = Clinique::where('nom', 'Sousse')->sole();
    // Mardi à Tunis et mercredi à Sousse, 08:00–12:00.
    $this->plage = fn ($fiche, Clinique $clinique, int $jour) => Disponibilite::create([
        'praticien_id' => $fiche->id, 'clinique_id' => $clinique->id,
        'jour_semaine' => $jour, 'debut_minutes' => 480, 'fin_minutes' => 720,
    ]);
    $this->mardi = ($this->plage)($this->fiche, $this->tunis, 2);
    ($this->plage)($this->fiche, $this->sousse, 3);
    $this->patient = Patient::factory()->create(['first_name' => 'Amel', 'last_name' => 'Trabelsi']);
    $this->rdv = fn ($fiche, Clinique $clinique, string $debut, array $attributs = []) => RendezVous::factory()->create([
        'patient_id' => $this->patient->id, 'praticien_id' => $fiche->id, 'clinique_id' => $clinique->id,
        'debut' => CarbonImmutable::parse($debut, 'Africa/Tunis'),
        'fin' => CarbonImmutable::parse($debut, 'Africa/Tunis')->addMinutes(20),
        'motif' => 'Douleurs thoraciques',
        ...$attributs,
    ]);
    $this->rdvMardi = ($this->rdv)($this->fiche, $this->tunis, '2026-10-13 09:00');
});

function conflits($fiche): array
{
    return app(ConflictDetector::class)->pour($fiche)->pluck('id')->all();
}

it('flags an appointment hit by a new absence and keeps it confirmed', function () {
    $this->actingAs($this->medecin)
        ->post(route('praticien.absences.store'), ['debut' => '2026-10-13T08:00', 'fin' => '2026-10-13T12:00', 'clinique_id' => ''])
        ->assertSessionHasNoErrors();

    expect($this->rdvMardi->fresh()->statut)->toBe(StatutRendezVous::Confirme)
        ->and(conflits($this->fiche))->toBe([$this->rdvMardi->id]);

    $notification = $this->medecin->notifications()->sole();
    expect($notification->type)->toBe(ConflitDisponibilites::class)
        ->and($notification->data['type'])->toBe('rendez-vous.conflit')
        ->and($notification->data['message'])->toBe('1 rendez-vous confirmé est désormais hors de vos disponibilités. Consultez votre agenda pour le déplacer ou l’annuler.')
        ->and(json_encode($notification->data))->not->toContain('Douleurs');
});

it('flags an appointment left outside a deleted range', function () {
    $this->actingAs($this->medecin)
        ->delete(route('praticien.disponibilites.destroy', $this->mardi))
        ->assertRedirect();

    expect(conflits($this->fiche))->toBe([$this->rdvMardi->id])
        ->and($this->medecin->notifications()->count())->toBe(1);
});

it('alerts each attached practitioner with an appointment on a new closure day', function () {
    $collegue = praticienWithFiche(['Tunis']);
    ($this->plage)($collegue->praticien, $this->tunis, 2);
    ($this->rdv)($collegue->praticien, $this->tunis, '2026-10-13 10:00', ['patient_id' => Patient::factory()->create()->id]);
    $sansRendezVous = praticienWithFiche(['Tunis']);
    ($this->plage)($sansRendezVous->praticien, $this->tunis, 2);

    $this->actingAs($this->admin)
        ->post(route('administratif.referentiel.fermetures.store', $this->tunis), ['date' => '2026-10-13', 'libelle' => 'Travaux'])
        ->assertSessionHasNoErrors();

    expect($this->medecin->notifications()->count())->toBe(1)
        ->and($collegue->notifications()->count())->toBe(1)
        ->and($sansRendezVous->notifications()->count())->toBe(0);
});

it('keeps an appointment that still fits after a longer duration', function () {
    Event::fake([DisponibilitesModifiees::class]);
    $specialite = $this->fiche->specialite;

    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.specialites.update', $specialite), [
            'libelle' => $specialite->libelle, 'duree_minutes' => 30, 'active' => true,
        ])
        ->assertSessionHasNoErrors();

    Event::assertDispatched(DisponibilitesModifiees::class, fn ($e) => $e->praticienId === $this->fiche->id);
    expect(conflits($this->fiche))->toBe([]);
});

it('flags appointments in a clinic the practitioner no longer works in (Review Focus 3)', function () {
    $rdvSousse = ($this->rdv)($this->fiche, $this->sousse, '2026-10-14 09:00');
    // La plage doit disparaître avant le rattachement (contrainte de la base).
    Disponibilite::where('clinique_id', $this->sousse->id)->delete();

    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.praticiens.update', $this->medecin), [
            'specialite_id' => $this->fiche->specialite_id, 'cliniques' => [$this->tunis->id],
        ])
        ->assertSessionHasNoErrors();

    expect(conflits($this->fiche))->toBe([$rdvSousse->id])
        ->and($rdvSousse->fresh()->statut)->toBe(StatutRendezVous::Confirme)
        ->and($this->medecin->notifications()->count())->toBe(1);
});

it('still draws an appointment of a detached clinic in the agenda, with that clinic', function () {
    $rdvSousse = ($this->rdv)($this->fiche, $this->sousse, '2026-10-14 09:00');
    Disponibilite::where('clinique_id', $this->sousse->id)->delete();
    $this->fiche->cliniques()->detach($this->sousse->id);

    $this->actingAs($this->medecin)
        ->get(route('praticien.agenda', ['date' => '2026-10-14']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('agenda.rendezVous', fn ($liste) => collect($liste)->pluck('id')->contains($rdvSousse->id))
            ->where('agenda.cliniques', fn ($liste) => collect($liste)->pluck('id')->contains($this->sousse->id)));
});

it('flags appointments of a deactivated clinic or specialty', function () {
    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.cliniques.update', $this->tunis), [
            'nom' => 'Tunis', 'ville' => 'Tunis', 'adresse' => '', 'couleur' => '#1F6F8B', 'active' => false,
        ])
        ->assertSessionHasNoErrors();

    expect(conflits($this->fiche))->toBe([$this->rdvMardi->id])
        ->and($this->medecin->notifications()->count())->toBe(1);

    $this->tunis->update(['active' => true]);
    $this->fiche->specialite->update(['active' => false]);

    expect(conflits($this->fiche->fresh()))->toBe([$this->rdvMardi->id]);
});

it('ignores past and cancelled appointments', function () {
    ($this->rdv)($this->fiche, $this->tunis, '2026-10-13 10:00', [
        'statut' => StatutRendezVous::Annule, 'annule_par' => Role::Patient, 'annule_le' => now(),
    ]);
    ($this->rdv)($this->fiche, $this->tunis, '2026-10-05 09:00');
    Absence::create([
        'praticien_id' => $this->fiche->id, 'clinique_id' => null,
        'debut' => CarbonImmutable::parse('2026-10-01 00:00', 'Africa/Tunis'),
        'fin' => CarbonImmutable::parse('2026-10-31 00:00', 'Africa/Tunis'),
    ]);

    expect(conflits($this->fiche))->toBe([$this->rdvMardi->id]);
});

it('sends nothing when no appointment is affected', function () {
    $this->actingAs($this->medecin)
        ->post(route('praticien.disponibilites.store'), [
            'jour' => 4, 'clinique_id' => $this->tunis->id, 'debut' => '08:00', 'fin' => '12:00',
        ])
        ->assertSessionHasNoErrors();

    expect($this->medecin->notifications()->count())->toBe(0);
});

it('lists the conflicts on the agenda and availability pages', function () {
    $this->mardi->delete();
    $conflit = fn (Assert $page) => $page
        ->has('conflits', 1)
        ->where('conflits.0.id', $this->rdvMardi->id)
        ->where('conflits.0.patientNom', 'Amel Trabelsi')
        ->where('conflits.0.cliniqueNom', 'Tunis')
        ->where('conflits.0.debut', '2026-10-13T09:00:00+01:00')
        ->missing('conflits.0.motif');

    $this->actingAs($this->medecin)->get(route('praticien.agenda'))->assertInertia($conflit);
    $this->actingAs($this->medecin)->get(route('praticien.disponibilites.index'))->assertInertia($conflit);
});
