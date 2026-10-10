<?php

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Enums\UserStatus;
use App\Models\Patient;
use App\Models\RendezVous;
use App\Notifications\RendezVous\RappelRendezVous;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->maintenant = CarbonImmutable::parse('2026-10-12 10:00', 'Africa/Tunis'); // lundi
    Carbon::setTestNow($this->maintenant);
    $this->compte = userWithRole(Role::Patient);
    $this->patient = Patient::factory()->create(['user_id' => $this->compte->id]);
    // Rendez-vous du patient, réservé une semaine avant son début sauf mention contraire.
    $this->rdv = fn (CarbonImmutable $debut, array $attributs = []) => RendezVous::factory()->create([
        'patient_id' => $this->patient->id,
        'debut' => $debut,
        'fin' => $debut->addMinutes(20),
        'created_at' => $debut->subWeek(),
        ...$attributs,
    ]);
    Notification::fake();
});

it('waits until the appointment is 24 hours away', function () {
    $rdv = ($this->rdv)($this->maintenant->addHours(24)->addMinute());

    $this->artisan('rendez-vous:rappels')->assertSuccessful();

    Notification::assertNothingSent();
    expect($rdv->fresh()->rappel_envoye_le)->toBeNull();
});

it('reminds an appointment starting within 24 hours', function () {
    $rdv = ($this->rdv)($this->maintenant->addHours(23)->addMinutes(50));

    $this->artisan('rendez-vous:rappels')->assertSuccessful();

    Notification::assertSentToTimes($this->compte, RappelRendezVous::class, 1);
    expect($rdv->fresh()->rappel_envoye_le)->not->toBeNull();
});

it('sends a single reminder when the command runs twice', function () {
    ($this->rdv)($this->maintenant->addHours(23)->addMinutes(50));

    $this->artisan('rendez-vous:rappels')->assertSuccessful();
    Carbon::setTestNow($this->maintenant->addMinutes(15));
    $this->artisan('rendez-vous:rappels')->assertSuccessful();

    Notification::assertSentToTimes($this->compte, RappelRendezVous::class, 1);
});

it('respects a patient who turned reminders off', function () {
    $this->compte->forceFill(['rappels_actifs' => false])->save();
    $rdv = ($this->rdv)($this->maintenant->addHours(23));

    $this->artisan('rendez-vous:rappels')->assertSuccessful();

    Notification::assertNothingSent();
    expect($rdv->fresh()->rappel_envoye_le)->toBeNull();
});

it('skips cancelled appointments', function () {
    ($this->rdv)($this->maintenant->addHours(23), [
        'statut' => StatutRendezVous::Annule, 'annule_par' => Role::Patient, 'annule_le' => $this->maintenant,
    ]);

    $this->artisan('rendez-vous:rappels')->assertSuccessful();

    Notification::assertNothingSent();
});

it('skips appointments booked less than 24 hours ahead', function () {
    ($this->rdv)($this->maintenant->addHours(2), ['created_at' => $this->maintenant]);

    $this->artisan('rendez-vous:rappels')->assertSuccessful();

    Notification::assertNothingSent();
});

it('skips disabled accounts and records without an account', function () {
    $this->compte->forceFill(['status' => UserStatus::Disabled])->save();
    ($this->rdv)($this->maintenant->addHours(23));
    $sansCompte = Patient::factory()->create(['user_id' => null]);
    ($this->rdv)($this->maintenant->addHours(22), ['patient_id' => $sansCompte->id]);

    $this->artisan('rendez-vous:rappels')->assertSuccessful();

    Notification::assertNothingSent();
});

it('reminds the new appointment of a moved one, not the old one', function () {
    $ancien = ($this->rdv)($this->maintenant->addHours(20), [
        'statut' => StatutRendezVous::Annule, 'annule_par' => Role::Patient, 'annule_le' => $this->maintenant->subDays(2),
    ]);
    $nouveau = ($this->rdv)($this->maintenant->addHours(22), [
        'remplace_id' => $ancien->id, 'created_at' => $this->maintenant->subDays(2),
    ]);

    $this->artisan('rendez-vous:rappels')->assertSuccessful();

    Notification::assertSentToTimes($this->compte, RappelRendezVous::class, 1);
    Notification::assertSentTo($this->compte, RappelRendezVous::class, fn (RappelRendezVous $n) => $n->rdv->is($nouveau));
    expect($ancien->fresh()->rappel_envoye_le)->toBeNull();
});

it('gives only the date, time and clinic (RG-08)', function () {
    $rdv = ($this->rdv)($this->maintenant->addHours(23), ['motif' => 'Douleurs thoraciques']);

    $this->artisan('rendez-vous:rappels')->assertSuccessful();

    Notification::assertSentTo($this->compte, RappelRendezVous::class, function (RappelRendezVous $notification) use ($rdv) {
        $mail = $notification->toMail($this->compte);
        $html = (string) $mail->render();

        return $mail->subject === 'Rappel : votre rendez-vous MedLink de demain'
            && str_contains($html, 'mardi 13 octobre 2026')
            && str_contains($html, '09:00')
            && str_contains($html, e('Clinique MedLink '.$rdv->clinique->nom))
            && ! str_contains($html, 'Douleurs')
            && ! str_contains($html, e($rdv->praticien->user->name))
            && ! str_contains($html, e($rdv->praticien->specialite->libelle));
    });
});

it('says today when the reminder goes out on the day itself', function () {
    // Rappels réactivés le matin même : le rendez-vous de 18:00 n'est pas « demain ».
    $rdv = ($this->rdv)($this->maintenant->setTime(18, 0));

    $this->artisan('rendez-vous:rappels')->assertSuccessful();

    Notification::assertSentTo($this->compte, RappelRendezVous::class,
        fn (RappelRendezVous $notification) => $notification->toMail($this->compte)->subject === 'Rappel : votre rendez-vous MedLink d’aujourd’hui');
});

it('shows the reminder preference on the patient profile only', function () {
    $this->actingAs($this->compte)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('rappelsActifs', true));

    $this->actingAs(userWithRole(Role::Administratif))
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('rappelsActifs', null));
});

it('lets a patient turn reminders off and on', function () {
    $this->actingAs($this->compte)
        ->from(route('profile.edit'))
        ->put(route('settings.rappels.update'), ['rappels_actifs' => false])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($this->compte->fresh()->rappels_actifs)->toBeFalse();

    $this->actingAs($this->compte)->put(route('settings.rappels.update'), ['rappels_actifs' => true]);

    expect($this->compte->fresh()->rappels_actifs)->toBeTrue();
});

it('validates the reminder preference', function () {
    $this->actingAs($this->compte)
        ->put(route('settings.rappels.update'), ['rappels_actifs' => 'peut-être'])
        ->assertSessionHasErrors('rappels_actifs');
});

it('refuses the reminder preference to staff', function () {
    $this->actingAs(userWithRole(Role::Praticien))
        ->put(route('settings.rappels.update'), ['rappels_actifs' => false])
        ->assertForbidden();
});

it('schedules the reminders every 15 minutes without overlapping', function () {
    /** @var Event|null $event */
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event) => str_contains((string) $event->command, 'rendez-vous:rappels'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/15 * * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        // Un service arrêté en pleine exécution ne bloque pas les rappels 24 h (durée par défaut du verrou).
        ->and($event->expiresAt)->toBe(10);
});

it('drops a queued reminder when the appointment was cancelled meanwhile', function () {
    $rdv = ($this->rdv)($this->maintenant->addHours(23));
    $rappel = new RappelRendezVous($rdv);

    expect($rappel->shouldSend($this->compte, 'mail'))->toBeTrue();

    $rdv->update(['statut' => StatutRendezVous::Annule, 'annule_par' => Role::Praticien, 'annule_le' => now()]);

    expect($rappel->shouldSend($this->compte, 'mail'))->toBeFalse();
});
