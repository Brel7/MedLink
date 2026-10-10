<?php

use App\Administration\MotDePasseTemporaire;

/** Spec SP5 R5 : 16 caractères, sans caractère ambigu, conformes à la politique de mots de passe. */
it('generates 16 unambiguous characters with every required class', function () {
    foreach (range(1, 50) as $ignore) {
        $motDePasse = MotDePasseTemporaire::generer();

        expect(strlen($motDePasse))->toBe(16)
            ->and($motDePasse)->not->toMatch('/[O0Il1]/')
            ->and($motDePasse)->toMatch('/[A-Z]/')
            ->and($motDePasse)->toMatch('/[a-z]/')
            ->and($motDePasse)->toMatch('/[2-9]/')
            ->and($motDePasse)->toMatch('/[^A-Za-z0-9]/');
    }
});

it('never generates the same password twice in a row', function () {
    expect(MotDePasseTemporaire::generer())->not->toBe(MotDePasseTemporaire::generer());
});
