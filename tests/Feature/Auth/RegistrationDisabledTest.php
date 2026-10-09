<?php

use App\Models\User;

it('has no public registration', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [])->assertNotFound();
});

it('cannot delete an account (RG-07)', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->delete('/settings/profile', ['password' => 'password'])->assertMethodNotAllowed();

    expect(User::find($user->id))->not->toBeNull();
});

it('points visitors to account activation from the login page', function () {
    $this->get('/login')->assertOk()->assertInertia(fn ($page) => $page->component('auth/login'));

    expect(file_get_contents(resource_path('js/pages/auth/login.tsx')))->toContain('/activation');
});
