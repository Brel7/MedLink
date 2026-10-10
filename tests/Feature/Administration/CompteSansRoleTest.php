<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/** Spec SP5 R1 : un compte du personnel sans rôle ne voit que la page d'attente. */
beforeEach(fn () => $this->seed(RoleSeeder::class));

it('sends an account without role to the pending page, wherever it goes', function (string $adresse) {
    $compte = User::factory()->create();

    $this->actingAs($compte)->get($adresse)->assertRedirect(route('compte.en-attente'));
})->with(['/dashboard', '/administratif', '/dsi', '/praticien/agenda', '/notifications']);

it('lets an account without role manage its own account settings', function () {
    $this->actingAs(User::factory()->create())->get(route('profile.edit'))->assertOk();
});

it('shows the pending page to an account without role', function () {
    $this->actingAs(User::factory()->create())->get(route('compte.en-attente'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('security/compte-en-attente'));
});

it('still lets an account without role log out', function () {
    $this->actingAs(User::factory()->create())->post(route('logout'))->assertRedirect();

    $this->assertGuest();
});

it('sends an account with a role from the pending page to its own space', function () {
    $this->actingAs(userWithRole(Role::Patient))->get(route('compte.en-attente'))
        ->assertRedirect(route('patient.dashboard'));
});

it('keeps the pending page away from guests', function () {
    $this->get(route('compte.en-attente'))->assertRedirect(route('login'));
});
