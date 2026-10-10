<?php

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\AuditLog;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Patient;
use App\Models\RendezVous;
use App\Notifications\RendezVous\RendezVousConfirme;
use App\Notifications\RendezVous\RendezVousDeplace;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-12 07:00', 'Africa/Tunis')); // lundi
    $this->fiche = praticienWithFiche(['Tunis'])->praticien;
    $this->tunis = Clinique::where('nom', 'Tunis')->sole();
    Disponibilite::create([
        'praticien_id' => $this->fiche->id, 'clinique_id' => $this->tunis->id,
        'jour_semaine' => 1, 'debut_minutes' => 540, 'fin_minutes' => 660,
    ]);
    $this->compte = userWithRole(Role::Patient);
    $this->patient = Patient::factory()->create(['user_id' => $this->compte->id]);
    $debut = CarbonImmutable::parse('2026-10-19 09:00', 'Africa/Tunis');
    $this->ancien = RendezVous::factory()->create([
        'patient_id' => $this->patient->id, 'praticien_id' => $this->fiche->id, 'clinique_id' => $this->tunis->id,
        'debut' => $debut, 'fin' => $debut->addMinutes(20), 'motif' => 'Bilan annuel',
    ]);
});

function reporter(string $debut): TestResponse
{
    return test()->actingAs(test()->compte)->post(route('patient.rendez-vous.store'), [
        'praticien_id' => test()->fiche->id,
        'clinique_id' => test()->tunis->id,
        'debut' => $debut,
        'remplace_id' => test()->ancien->id,
    ]);
}

it('moves an appointment to another slot and sends a single email', function () {
    Notification::fake();

    reporter('2026-10-19T10:00:00+01:00')->assertRedirect(route('patient.rendez-vous.index'))->assertSessionHasNoErrors();

    $nouveau = RendezVous::query()->where('remplace_id', $this->ancien->id)->sole();
    expect($this->ancien->fresh()->statut)->toBe(StatutRendezVous::Annule)
        ->and($this->ancien->fresh()->annule_par)->toBe(Role::Patient)
        ->and($nouveau->statut)->toBe(StatutRendezVous::Confirme)
        ->and($nouveau->motif)->toBe('Bilan annuel')
        ->and(AuditLog::where('action', 'rendez_vous.moved')->sole()->context['ancien_id'])->toBe($this->ancien->id);

    Notification::assertSentToTimes($this->compte, RendezVousDeplace::class, 1);
    Notification::assertNotSentTo($this->compte, RendezVousConfirme::class);
    Notification::assertSentTo($this->compte, RendezVousDeplace::class, function (RendezVousDeplace $notification) {
        $html = (string) $notification->toMail($this->compte)->render();

        return str_contains($html, '09:00') && str_contains($html, '10:00') && ! str_contains($html, 'Bilan');
    });
});

it('moves to a slot overlapping the old appointment after the duration grew', function () {
    $this->fiche->specialite->update(['duree_minutes' => 30]);

    reporter('2026-10-19T09:00:00+01:00')->assertSessionHasNoErrors();

    $nouveau = RendezVous::query()->where('remplace_id', $this->ancien->id)->sole();
    expect($nouveau->fin->equalTo(CarbonImmutable::parse('2026-10-19 09:30', 'Africa/Tunis')))->toBeTrue()
        ->and($this->ancien->fresh()->statut)->toBe(StatutRendezVous::Annule);
});

it('keeps the old appointment when the new slot was just taken', function () {
    $autre = Patient::factory()->create();
    RendezVous::creating(function (RendezVous $rdv) use ($autre) {
        DB::table('rendez_vous')->insert([
            'patient_id' => $autre->id, 'praticien_id' => $rdv->praticien_id, 'clinique_id' => $rdv->clinique_id,
            'debut' => $rdv->getAttributes()['debut'], 'fin' => $rdv->getAttributes()['fin'],
            'statut' => 'confirme', 'created_at' => now(), 'updated_at' => now(),
        ]);
    });

    reporter('2026-10-19T10:00:00+01:00')->assertSessionHasErrors(['debut' => 'Ce créneau vient d’être réservé. Choisissez-en un autre.']);

    expect($this->ancien->fresh()->statut)->toBe(StatutRendezVous::Confirme);
});

it('refuses to move an appointment less than 24 hours ahead', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-18 09:30', 'Africa/Tunis'));

    reporter('2026-10-19T10:00:00+01:00')->assertSessionHasErrors(['debut' => 'Ce rendez-vous a lieu dans moins de 24 heures : contactez la clinique pour l’annuler ou le déplacer.']);

    expect($this->ancien->fresh()->statut)->toBe(StatutRendezVous::Confirme);
});

it('keeps the practitioner of the original appointment', function () {
    $autre = praticienWithFiche(['Tunis'])->praticien;
    Disponibilite::create([
        'praticien_id' => $autre->id, 'clinique_id' => $this->tunis->id,
        'jour_semaine' => 1, 'debut_minutes' => 840, 'fin_minutes' => 900,
    ]);

    $this->actingAs($this->compte)->post(route('patient.rendez-vous.store'), [
        'praticien_id' => $autre->id,
        'clinique_id' => $this->tunis->id,
        'debut' => '2026-10-19T14:00:00+01:00',
        'remplace_id' => $this->ancien->id,
    ])->assertSessionHasErrors(['debut' => 'Ce créneau n’est plus disponible. Choisissez-en un autre.']);

    expect($this->ancien->fresh()->statut)->toBe(StatutRendezVous::Confirme);
});
