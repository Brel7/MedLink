<?php

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

dataset('weak passwords', [
    'trop court' => 'Court1!a',
    'sans majuscule' => 'toutminuscule123!',
    'sans minuscule' => 'TOUTMAJUSCULE123!',
    'sans chiffre' => 'SansChiffres!!!!',
    'sans symbole' => 'SansSymbole12345',
]);

it('rejects weak passwords in every environment', function (string $password) {
    expect(Validator::make(['p' => $password], ['p' => Password::defaults()])->fails())->toBeTrue();
})->with('weak passwords');

it('accepts a strong password', function () {
    expect(Validator::make(['p' => 'Sousse-2026!Clinique'], ['p' => Password::defaults()])->passes())->toBeTrue();
});

it('explains the rule in french', function () {
    $errors = Validator::make(['p' => 'court'], ['p' => Password::defaults()])->errors()->all();

    expect(implode(' ', $errors))->toContain('12');
});

it('hashes with argon2id', fn () => expect(Hash::make('x'))->toStartWith('$argon2id$'));
