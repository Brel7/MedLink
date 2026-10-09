<?php

use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => config(['app.debug' => false]));

it('renders the 419 page in french', function () {
    Route::middleware('web')->get('/_test419', fn () => abort(419));

    $this->get('/_test419')->assertStatus(419)
        ->assertInertia(fn (Assert $page) => $page->component('errors/error-page')->where('status', 419));
});

it('renders a 404 page through inertia', function () {
    $this->get('/page-qui-n-existe-pas')->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('errors/error-page')->where('status', 404));
});

it('hides technical details on 500', function () {
    Route::middleware('web')->get('/_test500', fn () => throw new RuntimeException('SQLSTATE secret'));

    $this->get('/_test500')->assertStatus(500)
        ->assertDontSee('SQLSTATE')
        ->assertInertia(fn (Assert $page) => $page->component('errors/error-page')->where('status', 500));
});
