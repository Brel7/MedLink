<?php

use App\Enums\StatutRendezVous;
use App\Models\Praticien;
use App\Models\RendezVous;
use App\Models\User;
use App\RendezVous\ConflictDetector;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RendezVousDemoSeeder;
use Illuminate\Support\Carbon;

it('gives the demo patient three upcoming appointments on free slots and one no-show', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-12 08:00', 'Africa/Tunis'));
    $this->seed(DatabaseSeeder::class);

    $patient = User::where('email', 'patient@demo.medlink.tn')->sole()->patient;
    $rdv = RendezVous::where('patient_id', $patient->id)->get();

    expect($rdv->where('statut', StatutRendezVous::Confirme)->filter(fn ($r) => $r->debut->isFuture()))->toHaveCount(3)
        ->and($rdv->where('statut', StatutRendezVous::NonHonore)->filter(fn ($r) => $r->debut->isPast()))->toHaveCount(1)
        // Plus de 24 h à l'avance : le patient peut les déplacer ou les annuler pendant la démonstration.
        ->and($rdv->where('statut', StatutRendezVous::Confirme)->every(fn ($r) => $r->debut->greaterThan(now()->addDay())))->toBeTrue();

    foreach (Praticien::all() as $praticien) {
        expect(app(ConflictDetector::class)->pour($praticien))->toBeEmpty();
    }

    $this->seed(RendezVousDemoSeeder::class);
    expect(RendezVous::where('patient_id', $patient->id)->count())->toBe(4);
});
