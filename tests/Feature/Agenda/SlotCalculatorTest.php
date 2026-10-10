<?php

use App\Agenda\Slot;
use App\Agenda\SlotCalculator;
use App\Enums\UserStatus;
use App\Models\Absence;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Fermeture;
use App\Models\Praticien;
use App\Models\RendezVous;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

const TZ = 'Africa/Tunis';

function tunis(string $moment): CarbonImmutable
{
    return CarbonImmutable::parse($moment, TZ);
}

function plage(Praticien $fiche, string $clinique, int $jour, int $debut, int $fin): Disponibilite
{
    return Disponibilite::create([
        'praticien_id' => $fiche->id,
        'clinique_id' => Clinique::where('nom', $clinique)->sole()->id,
        'jour_semaine' => $jour,
        'debut_minutes' => $debut,
        'fin_minutes' => $fin,
    ]);
}

/** @return Collection<int, Slot> */
function creneaux(Praticien|array $fiches, string $from, string $to, ?string $clinique = null): Collection
{
    return app(SlotCalculator::class)->slots(
        collect(is_array($fiches) ? $fiches : [$fiches]),
        tunis($from),
        tunis($to),
        $clinique ? Clinique::where('nom', $clinique)->sole() : null,
    );
}

/** @param  Collection<int, Slot>  $slots */
function debuts(Collection $slots): array
{
    return $slots->map(fn (Slot $slot) => $slot->start->format('Y-m-d H:i'))->all();
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Carbon::setTestNow(tunis('2026-10-12 07:00')); // lundi
    $this->fiche = praticienWithFiche(['Tunis'])->praticien;
});

it('splits a range into consultation-length slots', function () {
    plage($this->fiche, 'Tunis', 1, 480, 600);

    $slots = creneaux($this->fiche, '2026-10-12', '2026-10-13');

    expect(debuts($slots))->toBe([
        '2026-10-12 08:00', '2026-10-12 08:20', '2026-10-12 08:40',
        '2026-10-12 09:00', '2026-10-12 09:20', '2026-10-12 09:40',
    ])->and($slots->first()->start->equalTo(tunis('2026-10-12 08:00')))->toBeTrue()
        ->and($slots->first()->end->equalTo(tunis('2026-10-12 08:20')))->toBeTrue()
        ->and($slots->first()->praticienId)->toBe($this->fiche->id)
        ->and($slots->first()->cliniqueId)->toBe(Clinique::where('nom', 'Tunis')->value('id'));
});

it('ignores a trailing remainder shorter than a consultation', function () {
    $cardio = praticienWithFiche(['Tunis'], 'Cardiologie', 30)->praticien;
    plage($cardio, 'Tunis', 1, 540, 610);

    expect(debuts(creneaux($cardio, '2026-10-12', '2026-10-13')))->toBe(['2026-10-12 09:00', '2026-10-12 09:30']);
});

it('keeps slots that end exactly when an absence starts', function () {
    plage($this->fiche, 'Tunis', 1, 480, 600);
    Absence::create(['praticien_id' => $this->fiche->id, 'debut' => tunis('2026-10-12 08:40'), 'fin' => tunis('2026-10-12 09:20')]);

    expect(debuts(creneaux($this->fiche, '2026-10-12', '2026-10-13')))
        ->toBe(['2026-10-12 08:00', '2026-10-12 08:20', '2026-10-12 09:20', '2026-10-12 09:40']);
});

it('removes every slot touched by a multi-day absence', function () {
    plage($this->fiche, 'Tunis', 1, 480, 600);
    Absence::create(['praticien_id' => $this->fiche->id, 'debut' => tunis('2026-10-13 12:00'), 'fin' => tunis('2026-10-19 08:30')]);

    $slots = debuts(creneaux($this->fiche, '2026-10-12', '2026-10-20'));

    expect($slots)->toHaveCount(10)
        ->and($slots)->toContain('2026-10-12 08:00', '2026-10-19 08:40')
        ->and($slots)->not->toContain('2026-10-19 08:00', '2026-10-19 08:20');
});

it('applies an absence limited to one clinic only to that clinic', function () {
    $fiche = praticienWithFiche(['Tunis', 'Sousse'])->praticien;
    plage($fiche, 'Tunis', 1, 480, 600);
    plage($fiche, 'Sousse', 2, 480, 600);
    Absence::create([
        'praticien_id' => $fiche->id,
        'clinique_id' => Clinique::where('nom', 'Tunis')->value('id'),
        'debut' => tunis('2026-10-12 00:00'),
        'fin' => tunis('2026-10-19 00:00'),
    ]);

    $slots = creneaux($fiche, '2026-10-12', '2026-10-19');

    expect($slots)->toHaveCount(6)
        ->and($slots->pluck('cliniqueId')->unique()->all())->toBe([Clinique::where('nom', 'Sousse')->value('id')]);
});

it('removes slots on a closure date for that clinic only', function () {
    $fiche = praticienWithFiche(['Tunis', 'Sousse'])->praticien;
    plage($fiche, 'Tunis', 1, 480, 600);
    plage($fiche, 'Sousse', 1, 660, 720);
    Fermeture::create(['clinique_id' => Clinique::where('nom', 'Tunis')->value('id'), 'date' => '2026-10-19', 'libelle' => 'Fermeture']);

    expect(debuts(creneaux($fiche, '2026-10-19', '2026-10-20')))
        ->toBe(['2026-10-19 11:00', '2026-10-19 11:20', '2026-10-19 11:40']);
});

it('returns no slots for an inactive clinic, specialty or disabled account', function (string $cible) {
    plage($this->fiche, 'Tunis', 1, 480, 600);
    expect(creneaux($this->fiche, '2026-10-12', '2026-10-19'))->not->toBeEmpty();

    match ($cible) {
        'clinique' => Clinique::where('nom', 'Tunis')->update(['active' => false]),
        'specialite' => $this->fiche->specialite->update(['active' => false]),
        'compte' => $this->fiche->user->forceFill(['status' => UserStatus::Disabled])->save(),
    };

    expect(creneaux($this->fiche, '2026-10-12', '2026-10-19'))->toBeEmpty();
})->with(['clinique', 'specialite', 'compte']);

it('returns zero slots when the specialty duration exceeds the range', function () {
    plage($this->fiche, 'Tunis', 1, 480, 580);
    $this->fiche->specialite->update(['duree_minutes' => 120]);

    expect(creneaux($this->fiche->fresh(), '2026-10-12', '2026-10-19'))->toBeEmpty();
});

it('excludes past slots and caps the window at the horizon', function () {
    Carbon::setTestNow(tunis('2026-10-12 08:50'));
    plage($this->fiche, 'Tunis', 1, 480, 600);

    $slots = creneaux($this->fiche, '2026-10-12', '2027-03-01');

    expect($slots->first()->start->format('Y-m-d H:i'))->toBe('2026-10-12 09:00')
        ->and($slots->last()->start->lessThan(tunis('2026-10-12 08:50')->addWeeks(8)))->toBeTrue()
        ->and($slots->last()->start->format('Y-m-d'))->toBe('2026-12-07');
});

it('filters by clinic and sorts across practitioners', function () {
    $sousse = praticienWithFiche(['Sousse'])->praticien;
    plage($this->fiche, 'Tunis', 1, 500, 540);
    plage($sousse, 'Sousse', 1, 480, 520);

    $tous = creneaux([$this->fiche, $sousse], '2026-10-12', '2026-10-13');
    expect($tous->map(fn (Slot $s) => $s->start->format('H:i').'#'.$s->praticienId)->all())->toBe([
        '08:00#'.$sousse->id,
        '08:20#'.$this->fiche->id,
        '08:20#'.$sousse->id,
        '08:40#'.$this->fiche->id,
    ]);

    expect(creneaux([$this->fiche, $sousse], '2026-10-12', '2026-10-13', 'Sousse')->pluck('praticienId')->unique()->all())
        ->toBe([$sousse->id]);
});

it('has no daylight saving shift in Africa/Tunis', function () {
    Carbon::setTestNow(tunis('2026-10-20 07:00'));
    plage($this->fiche, 'Tunis', 1, 480, 500);
    expect(debuts(creneaux($this->fiche, '2026-10-26', '2026-10-27')))->toBe(['2026-10-26 08:00']);

    Carbon::setTestNow(tunis('2027-03-20 07:00'));
    $slot = creneaux($this->fiche, '2027-03-29', '2027-03-30')->sole();
    expect($slot->start->format('H:i'))->toBe('08:00')
        ->and($slot->start->utc()->format('H:i'))->toBe('07:00');
});

it('stores absence bounds as absolute instants whatever the input timezone', function () {
    $absence = Absence::create([
        'praticien_id' => $this->fiche->id,
        'debut' => tunis('2026-10-12 08:40'),
        'fin' => tunis('2026-10-12 09:20'),
    ]);

    $utc = DB::selectOne(
        "select to_char(debut at time zone 'UTC', 'HH24:MI') as debut from absences where id = ?",
        [$absence->id],
    );

    expect($utc->debut)->toBe('07:40')
        ->and($absence->fresh()->debut->equalTo(tunis('2026-10-12 08:40')))->toBeTrue();
});

function rdv(Praticien $fiche, string $clinique, string $debut, string $fin): RendezVous
{
    return RendezVous::factory()->create([
        'praticien_id' => $fiche->id,
        'clinique_id' => Clinique::where('nom', $clinique)->sole()->id,
        'debut' => tunis($debut),
        'fin' => tunis($fin),
    ]);
}

it('hides a slot booked by a confirmed appointment', function () {
    plage($this->fiche, 'Tunis', 1, 480, 600);
    rdv($this->fiche, 'Tunis', '2026-10-12 09:00', '2026-10-12 09:20');

    expect(debuts(creneaux($this->fiche, '2026-10-12', '2026-10-13')))->toBe([
        '2026-10-12 08:00', '2026-10-12 08:20', '2026-10-12 08:40', '2026-10-12 09:20', '2026-10-12 09:40',
    ]);
});

it('shows the slot again once the appointment is cancelled', function () {
    plage($this->fiche, 'Tunis', 1, 540, 580);
    rdv($this->fiche, 'Tunis', '2026-10-12 09:00', '2026-10-12 09:20')
        ->update(['statut' => 'annule', 'annule_par' => 'patient', 'annule_le' => now()]);

    expect(debuts(creneaux($this->fiche, '2026-10-12', '2026-10-13')))->toBe(['2026-10-12 09:00', '2026-10-12 09:20']);
});

it('hides slots overlapping an appointment booked in another clinic', function () {
    $fiche = praticienWithFiche(['Tunis', 'Sousse'])->praticien;
    plage($fiche, 'Tunis', 1, 540, 600);
    rdv($fiche, 'Sousse', '2026-10-12 09:10', '2026-10-12 09:30');

    expect(debuts(creneaux($fiche, '2026-10-12', '2026-10-13')))->toBe(['2026-10-12 09:40']);
});

it('hides every slot an appointment overlaps after the specialty duration changed', function () {
    plage($this->fiche, 'Tunis', 1, 480, 600);
    rdv($this->fiche, 'Tunis', '2026-10-12 09:00', '2026-10-12 09:20');
    $this->fiche->specialite->update(['duree_minutes' => 30]);

    expect(debuts(creneaux($this->fiche->fresh(), '2026-10-12', '2026-10-13')))->toBe([
        '2026-10-12 08:00', '2026-10-12 08:30', '2026-10-12 09:30',
    ]);
});

/** @return Collection<int, Slot> */
function creneauxOuverts(Praticien|array $fiches, string $from, string $to, ?string $clinique = null): Collection
{
    return app(SlotCalculator::class)->ouverts(
        collect(is_array($fiches) ? $fiches : [$fiches]),
        tunis($from),
        tunis($to),
        $clinique ? Clinique::where('nom', $clinique)->sole() : null,
    );
}

it('lists open slots including past and booked ones, which the bookable slots exclude', function () {
    Carbon::setTestNow(tunis('2026-10-12 08:50'));
    plage($this->fiche, 'Tunis', 1, 480, 600);
    rdv($this->fiche, 'Tunis', '2026-10-12 09:20', '2026-10-12 09:40');

    expect(debuts(creneauxOuverts($this->fiche, '2026-10-12', '2026-10-13')))->toBe([
        '2026-10-12 08:00', '2026-10-12 08:20', '2026-10-12 08:40',
        '2026-10-12 09:00', '2026-10-12 09:20', '2026-10-12 09:40',
    ])->and(debuts(creneaux($this->fiche, '2026-10-12', '2026-10-13')))->toBe([
        '2026-10-12 09:00', '2026-10-12 09:40',
    ]);
});

it('does not cap open slots at the booking horizon', function () {
    plage($this->fiche, 'Tunis', 1, 480, 500);

    expect(creneauxOuverts($this->fiche, '2027-03-01', '2027-03-02'))->toHaveCount(1)
        ->and(creneaux($this->fiche, '2027-03-01', '2027-03-02'))->toBeEmpty();
});

it('still removes absences, closures and disabled records from open slots', function () {
    $fiche = praticienWithFiche(['Tunis', 'Sousse'])->praticien;
    plage($fiche, 'Tunis', 1, 480, 540);
    plage($fiche, 'Sousse', 1, 600, 660);
    Absence::create(['praticien_id' => $fiche->id, 'clinique_id' => Clinique::where('nom', 'Tunis')->value('id'), 'debut' => tunis('2026-10-12 08:20'), 'fin' => tunis('2026-10-12 08:40')]);
    Fermeture::create(['clinique_id' => Clinique::where('nom', 'Sousse')->value('id'), 'date' => '2026-10-12', 'libelle' => 'Fermeture']);

    expect(debuts(creneauxOuverts($fiche, '2026-10-12', '2026-10-13')))->toBe(['2026-10-12 08:00', '2026-10-12 08:40']);

    $fiche->user->forceFill(['status' => UserStatus::Disabled])->save();
    expect(creneauxOuverts($fiche, '2026-10-12', '2026-10-13'))->toBeEmpty();
});

it('counts a cancelled appointment slot as open and keeps the clinic filter', function () {
    $sousse = praticienWithFiche(['Sousse'])->praticien;
    plage($this->fiche, 'Tunis', 1, 480, 500);
    plage($sousse, 'Sousse', 1, 480, 500);

    expect(creneauxOuverts([$this->fiche, $sousse], '2026-10-12', '2026-10-13'))->toHaveCount(2)
        ->and(creneauxOuverts([$this->fiche, $sousse], '2026-10-12', '2026-10-13', 'Sousse')->pluck('praticienId')->all())->toBe([$sousse->id]);
});
