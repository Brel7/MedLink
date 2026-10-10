<?php

use App\Agenda\SlotCalculator;
use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\AuditLog;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Patient;
use App\Models\RendezVous;
use App\Notifications\RendezVous\AlerteAnnulation;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-12 08:00', 'Africa/Tunis')); // lundi
    $this->medecin = praticienWithFiche(['Tunis']);
    $this->fiche = $this->medecin->praticien;
    $this->tunis = Clinique::where('nom', 'Tunis')->sole();
    Disponibilite::create([
        'praticien_id' => $this->fiche->id, 'clinique_id' => $this->tunis->id,
        'jour_semaine' => 2, 'debut_minutes' => 480, 'fin_minutes' => 600,
    ]);
    $this->compte = userWithRole(Role::Patient);
    $this->patient = Patient::factory()->create(['user_id' => $this->compte->id, 'first_name' => 'Amel', 'last_name' => 'Trabelsi']);
});

function rdvMardi(string $heure, array $extra = []): RendezVous
{
    $debut = CarbonImmutable::parse("2026-10-13 {$heure}", 'Africa/Tunis');

    return RendezVous::factory()->create([
        'patient_id' => test()->patient->id,
        'praticien_id' => test()->fiche->id,
        'clinique_id' => test()->tunis->id,
        'debut' => $debut,
        'fin' => $debut->addMinutes(20),
        'motif' => 'Douleurs abdominales',
        ...$extra,
    ]);
}

it('cancels exactly 24 hours ahead and frees the slot', function () {
    $rdv = rdvMardi('08:00');

    $this->actingAs($this->compte)
        ->delete(route('patient.rendez-vous.destroy', $rdv))
        ->assertRedirect(route('patient.rendez-vous.index'))
        ->assertSessionHasNoErrors();

    $rdv->refresh();
    expect($rdv->statut)->toBe(StatutRendezVous::Annule)
        ->and($rdv->annule_par)->toBe(Role::Patient)
        ->and($rdv->annule_le)->not->toBeNull()
        ->and(AuditLog::where('action', 'rendez_vous.cancelled')->sole()->context['role'])->toBe('patient');

    $libres = app(SlotCalculator::class)->slots(collect([$this->fiche]), $rdv->debut, $rdv->fin);
    expect($libres)->toHaveCount(1);
});

it('refuses to cancel less than 24 hours ahead', function () {
    $rdv = rdvMardi('07:59');

    $this->actingAs($this->compte)
        ->delete(route('patient.rendez-vous.destroy', $rdv))
        ->assertSessionHasErrors(['debut' => 'Ce rendez-vous a lieu dans moins de 24 heures : contactez la clinique pour l’annuler ou le déplacer.']);

    expect($rdv->fresh()->statut)->toBe(StatutRendezVous::Confirme);
});

it('alerts the practitioner by email and in the portal without medical data', function () {
    Notification::fake();
    $rdv = rdvMardi('09:00');

    $this->actingAs($this->compte)->delete(route('patient.rendez-vous.destroy', $rdv));

    Notification::assertSentTo($this->medecin, AlerteAnnulation::class, function (AlerteAnnulation $notification) {
        $html = (string) $notification->toMail($this->medecin)->render();
        $portail = $notification->toArray($this->medecin);

        return $notification->via($this->medecin) === ['mail', 'database']
            && str_contains($html, 'mardi 13 octobre 2026')
            && ! str_contains($html, 'Trabelsi')
            && ! str_contains($html, 'Douleurs')
            && str_contains($portail['message'], 'Amel Trabelsi')
            && ! str_contains(json_encode($portail), 'Douleurs');
    });
});

it('returns 404 for an appointment of another patient', function () {
    $autre = RendezVous::factory()->create();

    $this->actingAs($this->compte)
        ->delete(route('patient.rendez-vous.destroy', $autre))
        ->assertNotFound();

    expect($autre->fresh()->statut)->toBe(StatutRendezVous::Confirme);
});

it('forbids cancelling an appointment twice', function () {
    $rdv = rdvMardi('09:00', ['statut' => StatutRendezVous::Annule, 'annule_par' => Role::Patient, 'annule_le' => now()]);

    $this->actingAs($this->compte)
        ->delete(route('patient.rendez-vous.destroy', $rdv))
        ->assertForbidden();
});
