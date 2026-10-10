<?php

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\RendezVous;
use App\RendezVous\BookingRules;
use Carbon\CarbonImmutable;

function rdvA(string $debut, StatutRendezVous $statut = StatutRendezVous::Confirme): RendezVous
{
    $rdv = new RendezVous;
    $rdv->debut = CarbonImmutable::parse($debut, 'Africa/Tunis');
    $rdv->statut = $statut;

    return $rdv;
}

beforeEach(function () {
    $this->rules = new BookingRules;
    $this->now = CarbonImmutable::parse('2026-10-12 08:00', 'Africa/Tunis');
});

it('requires booking at least an hour ahead', function () {
    expect($this->rules->delaiMinimumRespecte($this->now->addMinutes(59), $this->now))->toBeFalse()
        ->and($this->rules->delaiMinimumRespecte($this->now->addMinutes(60), $this->now))->toBeTrue();
});

it('lets a patient change an appointment until exactly 24 hours before', function () {
    expect($this->rules->modifiablePar(rdvA('2026-10-13 08:00'), Role::Patient, $this->now))->toBeTrue()
        ->and($this->rules->modifiablePar(rdvA('2026-10-13 07:59'), Role::Patient, $this->now))->toBeFalse();
});

it('lets staff change a future appointment at any time', function (Role $role) {
    expect($this->rules->modifiablePar(rdvA('2026-10-12 09:00'), $role, $this->now))->toBeTrue();
})->with([Role::Praticien, Role::Administratif]);

it('never lets anyone change a past or non-confirmed appointment', function (string $debut, StatutRendezVous $statut, Role $role) {
    expect($this->rules->modifiablePar(rdvA($debut, $statut), $role, $this->now))->toBeFalse();
})->with([
    'passé, praticien' => ['2026-10-12 07:00', StatutRendezVous::Confirme, Role::Praticien],
    'annulé, patient' => ['2026-10-20 09:00', StatutRendezVous::Annule, Role::Patient],
    'non honoré, administratif' => ['2026-10-20 09:00', StatutRendezVous::NonHonore, Role::Administratif],
    'futur, DSI' => ['2026-10-20 09:00', StatutRendezVous::Confirme, Role::Dsi],
]);

it('caps future appointments at five', function () {
    expect($this->rules->limiteAtteinte(4))->toBeFalse()
        ->and($this->rules->limiteAtteinte(5))->toBeTrue();
});
