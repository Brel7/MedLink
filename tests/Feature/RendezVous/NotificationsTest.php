<?php

use App\Enums\Role;
use App\Models\RendezVous;
use App\Notifications\RendezVous\AlerteAnnulation;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->medecin = praticienWithFiche(['Tunis']);
    $this->rdv = RendezVous::factory()->create(['praticien_id' => $this->medecin->praticien->id, 'motif' => 'Migraines']);
});

it('shares the unread count with staff', function () {
    $this->medecin->notify(new AlerteAnnulation($this->rdv, Role::Patient));
    $this->medecin->notify(new AlerteAnnulation($this->rdv, Role::Administratif));

    $this->actingAs($this->medecin)
        ->get(route('praticien.agenda'))
        ->assertInertia(fn (Assert $page) => $page->where('notifications.nonLues', 2));
});

it('does not share notifications with patients', function () {
    $this->actingAs(userWithRole(Role::Patient))
        ->get(route('patient.dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('notifications', null));
});

it('lists only the signed-in user notifications, latest first, without medical data', function () {
    $this->medecin->notify(new AlerteAnnulation($this->rdv, Role::Patient));
    $autre = praticienWithFiche(['Tunis']);
    $autre->notify(new AlerteAnnulation($this->rdv, Role::Patient));

    $reponse = $this->actingAs($this->medecin)->getJson(route('notifications.index'))->assertOk();

    expect($reponse->json())->toHaveCount(1)
        ->and($reponse->json('0.lue'))->toBeFalse()
        ->and($reponse->json('0.data.type'))->toBe('rendez-vous.annule')
        ->and($reponse->json('0.data'))->not->toHaveKey('motif')
        ->and(json_encode($reponse->json()))->not->toContain('Migraines');
});

it('caps the list at the 20 latest notifications', function () {
    foreach (range(1, 25) as $i) {
        $this->medecin->notify(new AlerteAnnulation($this->rdv, Role::Administratif));
    }

    expect($this->actingAs($this->medecin)->getJson(route('notifications.index'))->json())->toHaveCount(20);
});

it('marks every notification as read', function () {
    $this->medecin->notify(new AlerteAnnulation($this->rdv, Role::Patient));

    $this->actingAs($this->medecin)
        ->from(route('praticien.agenda'))
        ->post(route('notifications.read'))
        ->assertRedirect(route('praticien.agenda'));

    expect($this->medecin->unreadNotifications()->count())->toBe(0);
});

it('requires authentication', function () {
    $this->getJson(route('notifications.index'))->assertUnauthorized();
    $this->post(route('notifications.read'))->assertRedirect(route('login'));
});
