<?php

use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Envoi dépassant post_max_size (report du sous-projet 4) : PHP vide alors la requête, Laravel lève
 * PostTooLargeException. L'utilisateur voit une page claire en 413, jamais la trace technique.
 */
beforeEach(fn () => config(['app.debug' => false]));

it('shows a clear page for an oversized upload', function () {
    $this->seed(RoleSeeder::class);
    $medecin = praticienWithFiche(['Tunis']);

    $reponse = $this->actingAs($medecin)->call('POST', '/praticien/patients/1/documents', server: [
        'CONTENT_LENGTH' => (string) (1024 ** 3),
        'CONTENT_TYPE' => 'multipart/form-data; boundary=x',
    ]);

    $reponse->assertStatus(413)
        ->assertDontSee('PostTooLargeException')
        ->assertInertia(fn (Assert $page) => $page->component('errors/error-page')->where('status', 413));
});

it('shows the same page to a visitor', function () {
    $this->call('POST', '/login', server: ['CONTENT_LENGTH' => (string) (1024 ** 3)])
        ->assertStatus(413)
        ->assertInertia(fn (Assert $page) => $page->component('errors/error-page')->where('status', 413));
});
