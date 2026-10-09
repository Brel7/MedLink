<?php

use App\Enums\Role;
use App\Events\DisponibilitesModifiees;
use App\Models\Absence;
use App\Models\AuditLog;
use App\Models\Clinique;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-12 07:00', 'Africa/Tunis'));
    $this->user = praticienWithFiche(['Tunis', 'Sousse']);
    $this->fiche = $this->user->praticien;
});

function absencePayload(array $overrides = []): array
{
    return ['debut' => '2026-10-20T08:00', 'fin' => '2026-10-22T18:00', 'clinique_id' => '', ...$overrides];
}

it('creates an absence for one clinic or all clinics with audit and event', function () {
    Event::fake([DisponibilitesModifiees::class]);
    $tunis = Clinique::where('nom', 'Tunis')->value('id');

    $this->actingAs($this->user)
        ->post(route('praticien.absences.store'), absencePayload())
        ->assertRedirect(route('praticien.disponibilites.index'));
    $this->actingAs($this->user)
        ->post(route('praticien.absences.store'), absencePayload([
            'debut' => '2026-11-02T08:00', 'fin' => '2026-11-02T12:00', 'clinique_id' => $tunis,
        ]))
        ->assertSessionHasNoErrors();

    [$toutes, $tunisSeule] = Absence::orderBy('debut')->get()->all();
    expect($toutes->clinique_id)->toBeNull()
        ->and($toutes->debut->equalTo(CarbonImmutable::parse('2026-10-20 08:00', 'Africa/Tunis')))->toBeTrue()
        ->and($tunisSeule->clinique_id)->toBe($tunis)
        ->and(AuditLog::where('action', 'absence.created')->count())->toBe(2);
    Event::assertDispatchedTimes(DisponibilitesModifiees::class, 2);
});

it('stores no reason field', function () {
    $this->actingAs($this->user)
        ->post(route('praticien.absences.store'), absencePayload(['motif' => 'Hospitalisation']))
        ->assertSessionHasNoErrors();

    expect(Schema::hasColumn('absences', 'motif'))->toBeFalse()
        ->and(json_encode(AuditLog::where('action', 'absence.created')->sole()->context))->not->toContain('Hospitalisation');
});

it('validates absence input', function (array $overrides, string $field) {
    $this->actingAs($this->user)
        ->post(route('praticien.absences.store'), absencePayload($overrides))
        ->assertSessionHasErrors($field);

    expect(Absence::count())->toBe(0);
})->with([
    'fin avant le début' => [['fin' => '2026-10-20T07:00'], 'fin'],
    'plus d’un an' => [['fin' => '2027-10-25T08:00'], 'fin'],
    'début passé' => [['debut' => '2026-10-11T08:00'], 'debut'],
    'format invalide' => [['debut' => '20/10/2026'], 'debut'],
    'clinique non rattachée' => [['clinique_id' => 999999], 'clinique_id'],
]);

it('refuses overlapping absences with a validation error, not a 500', function () {
    Absence::create([
        'praticien_id' => $this->fiche->id,
        'debut' => CarbonImmutable::parse('2026-10-21 00:00', 'Africa/Tunis'),
        'fin' => CarbonImmutable::parse('2026-10-23 00:00', 'Africa/Tunis'),
    ]);

    $this->actingAs($this->user)
        ->post(route('praticien.absences.store'), absencePayload())
        ->assertSessionHasErrors(['debut' => 'Chevauche votre absence du 21/10/2026 00:00 au 23/10/2026 00:00.']);
});

it('converts a concurrent absence overlap into a validation error', function () {
    Absence::creating(function (Absence $absence) {
        DB::table('absences')->insert([
            'praticien_id' => $absence->praticien_id,
            'debut' => '2026-10-20 00:00+01',
            'fin' => '2026-10-25 00:00+01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $this->actingAs($this->user)
        ->post(route('praticien.absences.store'), absencePayload())
        ->assertSessionHasErrors(['debut' => 'Cette absence chevauche une autre de vos absences.']);
});

it('forbids deleting another practitioner absence', function () {
    $autre = praticienWithFiche(['Tunis'])->praticien;
    $absence = Absence::factory()->create(['praticien_id' => $autre->id]);

    $this->actingAs($this->user)
        ->delete(route('praticien.absences.destroy', $absence))
        ->assertForbidden();

    expect(Absence::find($absence->id))->not->toBeNull()
        ->and(AuditLog::where('action', 'access.denied')->where('user_id', $this->user->id)->count())->toBe(1);
});

it('deletes own absence with audit and event', function () {
    Event::fake([DisponibilitesModifiees::class]);
    $absence = Absence::factory()->create(['praticien_id' => $this->fiche->id]);

    $this->actingAs($this->user)
        ->delete(route('praticien.absences.destroy', $absence))
        ->assertRedirect(route('praticien.disponibilites.index'));

    expect(Absence::count())->toBe(0)
        ->and(AuditLog::where('action', 'absence.deleted')->sole()->context['debut'])->toEndWith('+01:00');
    Event::assertDispatched(DisponibilitesModifiees::class);
});

it('lists current and future absences on the availability page', function () {
    Absence::create([
        'praticien_id' => $this->fiche->id,
        'debut' => CarbonImmutable::parse('2026-10-01 08:00', 'Africa/Tunis'),
        'fin' => CarbonImmutable::parse('2026-10-02 08:00', 'Africa/Tunis'),
    ]);
    Absence::create([
        'praticien_id' => $this->fiche->id,
        'clinique_id' => Clinique::where('nom', 'Sousse')->value('id'),
        'debut' => CarbonImmutable::parse('2026-10-20 08:00', 'Africa/Tunis'),
        'fin' => CarbonImmutable::parse('2026-10-20 12:00', 'Africa/Tunis'),
    ]);

    $this->actingAs($this->user)
        ->get(route('praticien.disponibilites.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('absences', 1)
            ->where('absences.0.debut', '2026-10-20T08:00:00+01:00')
            ->where('absences.0.cliniqueNom', 'Sousse'));
});

it('refuses absence writes without a practitioner record', function () {
    $this->actingAs(userWithRole(Role::Praticien))
        ->post(route('praticien.absences.store'), absencePayload())
        ->assertForbidden();
});
