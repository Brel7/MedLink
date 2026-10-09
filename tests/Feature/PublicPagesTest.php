<?php

use Inertia\Testing\AssertableInertia as Assert;

it('renders the home page with clinics and specialties', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->component('welcome')
        ->where('clinics', ['Tunis', 'Sousse', 'Sfax'])
        ->where('specialties', ['Médecine générale', 'Cardiologie', 'Pédiatrie']));
});

it('renders the privacy policy with its version', function () {
    $this->get(route('privacy'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('legal/privacy')->where('version', '2026-10'));
});

it('declares french as the document language', function () {
    $this->get('/')->assertSee('<html lang="fr"', false);
});
