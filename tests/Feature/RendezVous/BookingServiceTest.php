<?php

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Patient;
use App\Models\Praticien;
use App\Models\RendezVous;
use App\Notifications\RendezVous\RendezVousConfirme;
use App\Notifications\RendezVous\RendezVousParLeStandard;
use App\RendezVous\BookingService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

function at(string $moment): CarbonImmutable
{
    return CarbonImmutable::parse($moment, 'Africa/Tunis');
}

/** Refus attendu de la réservation : renvoie le message porté par la clé `debut`. */
function refus(callable $reservation): string
{
    try {
        $reservation();
    } catch (ValidationException $e) {
        return $e->errors()['debut'][0];
    }

    throw new RuntimeException('La réservation aurait dû être refusée.');
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Carbon::setTestNow(at('2026-10-12 07:00')); // lundi
    $this->medecin = praticienWithFiche(['Tunis']);
    $this->fiche = $this->medecin->praticien;
    $this->tunis = Clinique::where('nom', 'Tunis')->sole();
    $this->tunis->update(['adresse' => '12, avenue de la Liberté, Tunis']);
    Disponibilite::create([
        'praticien_id' => $this->fiche->id, 'clinique_id' => $this->tunis->id,
        'jour_semaine' => 1, 'debut_minutes' => 480, 'fin_minutes' => 600,
    ]);
    $this->compte = userWithRole(Role::Patient);
    $this->patient = Patient::factory()->create(['user_id' => $this->compte->id]);
    $this->service = app(BookingService::class);
});

it('books a free slot and audits it without the reason', function () {
    $rdv = $this->service->reserver($this->patient, $this->fiche, $this->tunis, at('2026-10-12 09:00'), 'Douleurs', $this->compte);

    expect($rdv->statut)->toBe(StatutRendezVous::Confirme)
        ->and($rdv->fin->equalTo(at('2026-10-12 09:20')))->toBeTrue()
        ->and($rdv->reserve_par_user_id)->toBe($this->compte->id);

    $context = AuditLog::where('action', 'rendez_vous.created')->sole()->context;
    expect($context)->not->toHaveKey('motif')
        ->and($context['role'])->toBe('patient')
        ->and($context['debut'])->toBe('2026-10-12T09:00:00+01:00')
        ->and(json_encode($context))->not->toContain('Douleurs');
});

it('refuses a slot that is not offered', function (string $cas) {
    $clinique = $this->tunis;
    $debut = at('2026-10-12 09:00');

    match ($cas) {
        'hors grille' => $debut = at('2026-10-12 09:07'),
        'clinique non rattachée' => $clinique = Clinique::factory()->create(['nom' => 'Sfax']),
        'spécialité inactive' => $this->fiche->specialite->update(['active' => false]),
    };

    expect(refus(fn () => $this->service->reserver($this->patient, $this->fiche->fresh(), $clinique, $debut, null, $this->compte)))
        ->toBe('Ce créneau n’est plus disponible. Choisissez-en un autre.')
        ->and(RendezVous::count())->toBe(0);
})->with(['hors grille', 'clinique non rattachée', 'spécialité inactive']);

function cinqRendezVous(Patient $patient): void
{
    foreach (range(2, 6) as $jours) {
        $debut = now()->addDays($jours)->startOfHour();
        RendezVous::factory()->create(['patient_id' => $patient->id, 'debut' => $debut, 'fin' => $debut->copy()->addMinutes(20)]);
    }
}

it('refuses a sixth future appointment', function () {
    cinqRendezVous($this->patient);
    RendezVous::factory()->passe()->create(['patient_id' => $this->patient->id]);

    expect(refus(fn () => $this->service->reserver($this->patient, $this->fiche, $this->tunis, at('2026-10-12 09:00'), null, $this->compte)))
        ->toBe('Vous avez déjà 5 rendez-vous à venir. Annulez-en un pour en réserver un autre.');

    $admin = userWithRole(Role::Administratif);
    expect(refus(fn () => $this->service->reserver($this->patient, $this->fiche, $this->tunis, at('2026-10-12 09:00'), null, $admin)))
        ->toBe('Ce patient a déjà 5 rendez-vous à venir.');
});

it('allows a reschedule when the patient already has five', function () {
    cinqRendezVous($this->patient);
    $ancien = RendezVous::where('patient_id', $this->patient->id)->first();

    $nouveau = $this->service->reserver($this->patient, $this->fiche, $this->tunis, at('2026-10-12 09:00'), null, $this->compte, $ancien);

    expect($nouveau->remplace_id)->toBe($ancien->id)
        ->and($ancien->fresh()->statut)->toBe(StatutRendezVous::Annule)
        ->and($ancien->fresh()->annule_par)->toBe(Role::Patient)
        ->and(AuditLog::where('action', 'rendez_vous.moved')->sole()->context['ancien_id'])->toBe($ancien->id);
});

it('converts a concurrent booking of the same slot', function () {
    $autre = Patient::factory()->create();
    RendezVous::creating(function (RendezVous $rdv) use ($autre) {
        DB::table('rendez_vous')->insert([
            'patient_id' => $autre->id, 'praticien_id' => $rdv->praticien_id, 'clinique_id' => $rdv->clinique_id,
            'debut' => $rdv->getAttributes()['debut'], 'fin' => $rdv->getAttributes()['fin'],
            'statut' => 'confirme', 'created_at' => now(), 'updated_at' => now(),
        ]);
    });

    expect(refus(fn () => $this->service->reserver($this->patient, $this->fiche, $this->tunis, at('2026-10-12 09:00'), null, $this->compte)))
        ->toBe('Ce créneau vient d’être réservé. Choisissez-en un autre.')
        ->and(AuditLog::where('action', 'rendez_vous.created')->count())->toBe(0);
});

it('converts a concurrent appointment of the same patient', function () {
    $autreFiche = Praticien::factory()->create();
    $autreFiche->cliniques()->attach($this->tunis->id);
    RendezVous::creating(function (RendezVous $rdv) use ($autreFiche) {
        DB::table('rendez_vous')->insert([
            'patient_id' => $rdv->patient_id, 'praticien_id' => $autreFiche->id, 'clinique_id' => $rdv->clinique_id,
            'debut' => $rdv->getAttributes()['debut'], 'fin' => $rdv->getAttributes()['fin'],
            'statut' => 'confirme', 'created_at' => now(), 'updated_at' => now(),
        ]);
    });

    expect(refus(fn () => $this->service->reserver($this->patient, $this->fiche, $this->tunis, at('2026-10-12 09:00'), null, $this->compte)))
        ->toBe('Vous avez déjà un rendez-vous à cette heure-là.');
});

it('refuses less than an hour ahead for a patient but not for staff', function () {
    Carbon::setTestNow(at('2026-10-12 07:01'));

    expect(refus(fn () => $this->service->reserver($this->patient, $this->fiche, $this->tunis, at('2026-10-12 08:00'), null, $this->compte)))
        ->toBe('Ce créneau commence dans moins d’une heure : il ne peut plus être réservé en ligne.');

    $rdv = $this->service->reserver($this->patient, $this->fiche, $this->tunis, at('2026-10-12 08:00'), null, userWithRole(Role::Administratif));
    expect($rdv->exists)->toBeTrue();
});

it('queues the confirmation without medical data', function () {
    Notification::fake();

    $this->service->reserver($this->patient, $this->fiche, $this->tunis, at('2026-10-12 09:00'), 'Douleurs thoraciques', $this->compte);

    Notification::assertSentTo($this->compte, RendezVousConfirme::class, function (RendezVousConfirme $notification) {
        $html = (string) $notification->toMail($this->compte)->render();

        return str_contains($html, 'lundi 12 octobre 2026')
            && str_contains($html, '09:00')
            && str_contains($html, 'Tunis')
            && str_contains($html, '12, avenue de la Liberté, Tunis')
            && ! str_contains($html, 'Douleurs')
            && ! str_contains($html, 'Médecine générale')
            && ! str_contains($html, e($this->medecin->name));
    });
    Notification::assertNotSentTo($this->medecin, RendezVousParLeStandard::class);
});

it('notifies the practitioner in the portal when the front desk books', function () {
    Notification::fake();

    $this->service->reserver($this->patient, $this->fiche, $this->tunis, at('2026-10-12 09:00'), null, userWithRole(Role::Administratif));

    Notification::assertSentTo($this->medecin, RendezVousParLeStandard::class, function (RendezVousParLeStandard $notification) {
        return $notification->via($this->medecin) === ['database']
            && ! array_key_exists('motif', $notification->toArray($this->medecin));
    });
});

it('does not notify a record without an account or with a disabled account', function (string $cas) {
    Notification::fake();
    $patient = $cas === 'sans compte'
        ? Patient::factory()->create()
        : Patient::factory()->create(['user_id' => userWithRole(Role::Patient, ['status' => UserStatus::Disabled])->id]);

    $rdv = $this->service->reserver($patient, $this->fiche, $this->tunis, at('2026-10-12 09:00'), null, userWithRole(Role::Administratif));

    expect($rdv->exists)->toBeTrue();
    Notification::assertNotSentTo($this->compte, RendezVousConfirme::class);
    Notification::assertCount(1); // seulement l'alerte du praticien
})->with(['sans compte', 'compte désactivé']);

it('keeps the booking when mail sending is deferred to the queue', function () {
    Queue::fake();

    $rdv = $this->service->reserver($this->patient, $this->fiche, $this->tunis, at('2026-10-12 09:00'), null, $this->compte);

    expect(RendezVous::find($rdv->id))->not->toBeNull();
    Queue::assertPushed(SendQueuedNotifications::class);
});
