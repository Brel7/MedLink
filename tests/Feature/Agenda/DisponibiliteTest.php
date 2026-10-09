<?php

use App\Enums\Role;
use App\Events\DisponibilitesModifiees;
use App\Models\AuditLog;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Trajet;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->user = praticienWithFiche(['Tunis', 'Sousse']);
    $this->fiche = $this->user->praticien;
    $this->tunis = Clinique::where('nom', 'Tunis')->sole();
    $this->sousse = Clinique::where('nom', 'Sousse')->sole();
});

function rangePayload(array $overrides = []): array
{
    return [
        'jour' => 1,
        'clinique_id' => Clinique::where('nom', 'Tunis')->value('id'),
        'debut' => '08:00',
        'fin' => '12:00',
        ...$overrides,
    ];
}

function rangeFor($fiche, $clinique, int $jour = 1, int $debut = 480, int $fin = 720): Disponibilite
{
    return Disponibilite::create([
        'praticien_id' => $fiche->id,
        'clinique_id' => $clinique->id,
        'jour_semaine' => $jour,
        'debut_minutes' => $debut,
        'fin_minutes' => $fin,
    ]);
}

it('creates a weekly range for the signed-in practitioner', function () {
    Event::fake([DisponibilitesModifiees::class]);

    $this->actingAs($this->user)
        ->post(route('praticien.disponibilites.store'), rangePayload())
        ->assertRedirect(route('praticien.disponibilites.index'));

    $plage = Disponibilite::sole();
    expect($plage->praticien_id)->toBe($this->fiche->id)
        ->and([$plage->jour_semaine, $plage->debut_minutes, $plage->fin_minutes])->toBe([1, 480, 720])
        ->and(AuditLog::where('action', 'disponibilite.created')->sole()->user_id)->toBe($this->user->id);

    Event::assertDispatched(DisponibilitesModifiees::class, fn ($e) => $e->praticienId === $this->fiche->id);
});

it('ignores a praticien_id sent in the request', function () {
    $autre = praticienWithFiche(['Tunis'])->praticien;

    $this->actingAs($this->user)
        ->post(route('praticien.disponibilites.store'), rangePayload(['praticien_id' => $autre->id]))
        ->assertSessionHasNoErrors();

    expect(Disponibilite::sole()->praticien_id)->toBe($this->fiche->id)
        ->and(Disponibilite::where('praticien_id', $autre->id)->exists())->toBeFalse();
});

it('refuses overlap with a precise message', function () {
    rangeFor($this->fiche, $this->tunis);

    $this->actingAs($this->user)
        ->post(route('praticien.disponibilites.store'), rangePayload([
            'clinique_id' => $this->sousse->id,
            'debut' => '11:00',
            'fin' => '13:00',
        ]))
        ->assertSessionHasErrors(['debut' => 'Chevauche votre plage du lundi 08:00–12:00 à Tunis.']);

    expect(Disponibilite::count())->toBe(1);
});

it('converts a concurrent exclusion violation into a validation error', function () {
    // Simule une écriture concurrente entre la vérification applicative et l'insertion.
    Disponibilite::creating(function (Disponibilite $plage) {
        DB::table('disponibilites')->insert([
            'praticien_id' => $plage->praticien_id,
            'clinique_id' => $plage->clinique_id,
            'jour_semaine' => 1,
            'debut_minutes' => 480,
            'fin_minutes' => 720,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $this->actingAs($this->user)
        ->post(route('praticien.disponibilites.store'), rangePayload(['debut' => '08:00', 'fin' => '10:00']))
        ->assertRedirect()
        ->assertSessionHasErrors(['debut' => 'Cette plage chevauche une autre de vos plages.']);

    expect(AuditLog::where('action', 'disponibilite.created')->count())->toBe(0);
});

it('validates range input', function (array $overrides, string $field) {
    $this->actingAs($this->user)
        ->post(route('praticien.disponibilites.store'), rangePayload($overrides))
        ->assertSessionHasErrors($field);

    expect(Disponibilite::count())->toBe(0);
})->with([
    'avant 07:00' => [['debut' => '06:30'], 'debut'],
    'après 21:00' => [['fin' => '21:30'], 'fin'],
    'pas de 5 minutes' => [['debut' => '08:03'], 'debut'],
    'début après la fin' => [['debut' => '12:00', 'fin' => '08:00'], 'fin'],
    'format invalide' => [['debut' => '8h'], 'debut'],
    'jour invalide' => [['jour' => 8], 'jour'],
]);

it('refuses a range shorter than one consultation', function () {
    $cardio = praticienWithFiche(['Tunis'], 'Cardiologie', 30);

    $this->actingAs($cardio)
        ->post(route('praticien.disponibilites.store'), rangePayload(['debut' => '08:00', 'fin' => '08:20']))
        ->assertSessionHasErrors(['fin' => 'La plage doit durer au moins une consultation (30 min).']);
});

it('refuses a clinic the practitioner is not attached to, or an inactive one', function () {
    $sfax = Clinique::factory()->create(['nom' => 'Sfax']);

    $this->actingAs($this->user)
        ->post(route('praticien.disponibilites.store'), rangePayload(['clinique_id' => $sfax->id]))
        ->assertSessionHasErrors('clinique_id');

    $this->sousse->update(['active' => false]);
    $this->actingAs($this->user)
        ->post(route('praticien.disponibilites.store'), rangePayload(['clinique_id' => $this->sousse->id]))
        ->assertSessionHasErrors('clinique_id');

    expect(Disponibilite::count())->toBe(0);
});

it('updates and deletes own ranges with audit and event', function () {
    Event::fake([DisponibilitesModifiees::class]);
    $plage = rangeFor($this->fiche, $this->tunis);

    $this->actingAs($this->user)
        ->put(route('praticien.disponibilites.update', $plage), rangePayload(['debut' => '09:00']))
        ->assertSessionHasNoErrors();

    expect($plage->fresh()->debut_minutes)->toBe(540)
        ->and(AuditLog::where('action', 'disponibilite.updated')->sole()->context['changes']['debut_minutes'])->toBe([480, 540]);

    $this->actingAs($this->user)
        ->delete(route('praticien.disponibilites.destroy', $plage))
        ->assertRedirect(route('praticien.disponibilites.index'));

    expect(Disponibilite::count())->toBe(0)
        ->and(AuditLog::where('action', 'disponibilite.deleted')->count())->toBe(1);
    Event::assertDispatchedTimes(DisponibilitesModifiees::class, 2);
});

it('lets a range be moved without colliding with itself', function () {
    $plage = rangeFor($this->fiche, $this->tunis);

    $this->actingAs($this->user)
        ->put(route('praticien.disponibilites.update', $plage), rangePayload(['debut' => '08:00', 'fin' => '11:00']))
        ->assertSessionHasNoErrors();

    expect($plage->fresh()->fin_minutes)->toBe(660);
});

it('forbids editing or deleting another practitioner range', function () {
    $autre = praticienWithFiche(['Tunis'])->praticien;
    $plageAutre = rangeFor($autre, $this->tunis);

    $this->actingAs($this->user)
        ->put(route('praticien.disponibilites.update', $plageAutre), rangePayload(['debut' => '09:00']))
        ->assertForbidden();
    $this->actingAs($this->user)
        ->delete(route('praticien.disponibilites.destroy', $plageAutre))
        ->assertForbidden();

    expect($plageAutre->fresh()->debut_minutes)->toBe(480)
        ->and(AuditLog::where('action', 'access.denied')->where('user_id', $this->user->id)->count())->toBe(2);
});

it('forbids administratif staff from writing availability', function () {
    $this->actingAs(userWithRole(Role::Administratif))
        ->post(route('praticien.disponibilites.store'), rangePayload())
        ->assertForbidden();

    expect(Disponibilite::count())->toBe(0);
});

it('shows a notice and refuses writes without a practitioner record', function () {
    $sansFiche = userWithRole(Role::Praticien);

    $this->actingAs($sansFiche)
        ->get(route('praticien.disponibilites.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('praticien/disponibilites')
            ->where('fiche', false)
            ->where('plages', []));

    $this->actingAs($sansFiche)
        ->post(route('praticien.disponibilites.store'), rangePayload())
        ->assertForbidden();
});

it('lists ranges with their slot count, including zero', function () {
    rangeFor($this->fiche, $this->tunis, 1, 480, 580);
    rangeFor($this->fiche, $this->sousse, 2, 480, 720);
    $this->fiche->specialite->update(['duree_minutes' => 120]);

    $this->actingAs($this->user)
        ->get(route('praticien.disponibilites.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('fiche', true)
            ->where('dureeMinutes', 120)
            ->has('plages', 2)
            ->where('plages.0.debut', '08:00')
            ->where('plages.0.cliniqueNom', 'Tunis')
            ->where('plages.0.nbCreneaux', 0)
            ->where('plages.1.nbCreneaux', 2));
});

it('keeps listing ranges of a deactivated clinic but stops offering it', function () {
    rangeFor($this->fiche, $this->sousse);
    $this->sousse->update(['active' => false]);

    $this->actingAs($this->user)
        ->get(route('praticien.disponibilites.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('plages', 1)
            ->where('plages.0.cliniqueActive', false)
            ->where('cliniques', fn ($cliniques) => collect($cliniques)->pluck('nom')->all() === ['Tunis']));
});

function trajet(string $a, string $b, int $minutes): Trajet
{
    [$x, $y] = [Clinique::where('nom', $a)->value('id'), Clinique::where('nom', $b)->value('id')];

    return Trajet::create(['clinique_a_id' => min($x, $y), 'clinique_b_id' => max($x, $y), 'duree_minutes' => $minutes]);
}

it('requires the travel time after a range in another clinic', function () {
    trajet('Tunis', 'Sousse', 180);
    rangeFor($this->fiche, $this->tunis);

    $this->actingAs($this->user)
        ->post(route('praticien.disponibilites.store'), rangePayload([
            'clinique_id' => $this->sousse->id, 'debut' => '13:00', 'fin' => '15:00',
        ]))
        ->assertSessionHasErrors(['debut' => 'Prévoyez 3 h de trajet entre Tunis et Sousse : votre plage de Tunis se termine à 12:00.']);
});

it('requires the travel time before a range in another clinic', function () {
    trajet('Tunis', 'Sousse', 210);
    rangeFor($this->fiche, $this->sousse, 1, 840, 1020);

    $this->actingAs($this->user)
        ->post(route('praticien.disponibilites.store'), rangePayload())
        ->assertSessionHasErrors(['debut' => 'Prévoyez 3 h 30 de trajet entre Sousse et Tunis : votre plage de Sousse commence à 14:00.']);
});

it('accepts a range once the travel time is respected', function () {
    trajet('Tunis', 'Sousse', 180);
    rangeFor($this->fiche, $this->tunis);

    $this->actingAs($this->user)
        ->post(route('praticien.disponibilites.store'), rangePayload([
            'clinique_id' => $this->sousse->id, 'debut' => '15:00', 'fin' => '17:00',
        ]))
        ->assertSessionHasNoErrors();

    expect(Disponibilite::count())->toBe(2);
});

it('falls back to a one hour floor when no travel time is configured', function () {
    rangeFor($this->fiche, $this->tunis);

    $this->actingAs($this->user)
        ->post(route('praticien.disponibilites.store'), rangePayload([
            'clinique_id' => $this->sousse->id, 'debut' => '12:30', 'fin' => '14:00',
        ]))
        ->assertSessionHasErrors(['debut' => 'Prévoyez 1 h de trajet entre Tunis et Sousse : votre plage de Tunis se termine à 12:00.']);
});

it('converts a concurrent travel-floor violation into a validation error', function () {
    $sousse = $this->sousse->id;
    Disponibilite::creating(function (Disponibilite $plage) use ($sousse) {
        DB::table('disponibilites')->insert([
            'praticien_id' => $plage->praticien_id,
            'clinique_id' => $sousse,
            'jour_semaine' => 1,
            'debut_minutes' => 720,
            'fin_minutes' => 780,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $this->actingAs($this->user)
        ->post(route('praticien.disponibilites.store'), rangePayload())
        ->assertSessionHasErrors(['debut' => 'Cette plage est trop proche d’une de vos plages dans une autre clinique.']);
});

it('flags existing ranges that no longer leave enough travel time', function () {
    rangeFor($this->fiche, $this->tunis);
    rangeFor($this->fiche, $this->sousse, 1, 780, 900);
    trajet('Tunis', 'Sousse', 180);

    $this->actingAs($this->user)
        ->get(route('praticien.disponibilites.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('plages.0.alerteTrajet', 'Trajet trop court avec votre plage de Sousse (13:00–15:00) : prévoyez 3 h.')
            ->where('plages.1.alerteTrajet', 'Trajet trop court avec votre plage de Tunis (08:00–12:00) : prévoyez 3 h.'));
});
