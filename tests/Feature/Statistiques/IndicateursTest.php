<?php

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\AuditLog;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Patient;
use App\Models\RendezVous;
use App\Statistiques\IndicateursActivite;
use App\Statistiques\Periode;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;

/**
 * ADM-05, spec SP5 R10 : indicateurs d'activité. Jeu fixe, « maintenant » = mercredi 14 octobre 2026
 * à 12 h (Tunis), période du lundi 5 au dimanche 18 octobre :
 *  - Tunis, médecine générale (créneaux de 20 min, lundis 8 h à 9 h) : 6 créneaux ouverts ;
 *  - Sousse, cardiologie (30 min, mardis 9 h à 10 h) : 4 créneaux ouverts.
 */
beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-14 12:00', 'Africa/Tunis'));

    $this->admin = userWithRole(Role::Administratif);
    $this->tunis = Clinique::firstOrCreate(['nom' => 'Tunis'], ['ville' => 'Tunis', 'couleur' => '#1F6F8B']);
    $this->sousse = Clinique::firstOrCreate(['nom' => 'Sousse'], ['ville' => 'Sousse', 'couleur' => '#8B5E1F']);
    $this->generaliste = praticienWithFiche(['Tunis'], 'Médecine générale', 20)->praticien;
    $this->cardiologue = praticienWithFiche(['Sousse'], 'Cardiologie', 30)->praticien;

    foreach ([[$this->generaliste, $this->tunis, 1, 480, 540], [$this->cardiologue, $this->sousse, 2, 540, 600]] as [$fiche, $clinique, $jour, $debut, $fin]) {
        Disponibilite::create([
            'praticien_id' => $fiche->id, 'clinique_id' => $clinique->id,
            'jour_semaine' => $jour, 'debut_minutes' => $debut, 'fin_minutes' => $fin,
        ]);
    }

    // Rendez-vous d'un praticien à un instant de Tunis ; un patient neuf par rendez-vous sauf indication.
    $this->prendre = function (string $debut, int $minutes, string $statut, $fiche, Clinique $clinique, ?RendezVous $remplace = null, ?Patient $patient = null): RendezVous {
        $debut = CarbonImmutable::parse($debut, 'Africa/Tunis');
        $rdv = RendezVous::factory()->create([
            'patient_id' => ($patient ?? Patient::factory()->create())->id,
            'praticien_id' => $fiche->id,
            'clinique_id' => $clinique->id,
            'debut' => $debut,
            'fin' => $debut->addMinutes($minutes),
            'remplace_id' => $remplace?->id,
        ]);

        if ($statut === 'annule') {
            $rdv->update(['statut' => StatutRendezVous::Annule, 'annule_par' => Role::Patient, 'annule_le' => now()]);
        } elseif ($statut === 'non_honore') {
            $rdv->update(['statut' => StatutRendezVous::NonHonore]);
        }

        return $rdv;
    };

    $this->jeuDeDonnees = function () {
        $p = $this->prendre;
        $p('2026-10-05 08:00', 20, 'confirme', $this->generaliste, $this->tunis);   // honoré
        $p('2026-10-05 08:20', 20, 'non_honore', $this->generaliste, $this->tunis); // non honoré
        $p('2026-10-05 08:40', 20, 'annule', $this->generaliste, $this->tunis);     // annulé (sans remplacement)
        $remplace = $p('2026-10-12 08:00', 20, 'annule', $this->generaliste, $this->tunis); // reporté
        $p('2026-10-12 08:20', 20, 'confirme', $this->generaliste, $this->tunis, $remplace); // honoré, remplace le précédent
        $p('2026-10-06 09:00', 30, 'confirme', $this->cardiologue, $this->sousse);  // honoré
        $p('2026-10-13 09:00', 30, 'confirme', $this->cardiologue, $this->sousse);  // honoré
        $p('2026-10-13 09:30', 30, 'non_honore', $this->cardiologue, $this->sousse); // non honoré
    };

    $this->periode = fn (string $du = '2026-10-05', string $au = '2026-10-18') => new Periode(
        CarbonImmutable::parse($du, 'Africa/Tunis'),
        CarbonImmutable::parse($au, 'Africa/Tunis'),
    );
});

it('computes every indicator on a fixed set of appointments', function () {
    ($this->jeuDeDonnees)();

    $res = app(IndicateursActivite::class)->calculer(($this->periode)());

    expect($res)->toMatchArray([
        'pris' => 8, 'honores' => 4, 'annules' => 1, 'reportes' => 1, 'non_honores' => 2,
        'creneaux_ouverts' => 10, 'creneaux_reserves' => 6,
    ])
        ->and($res['taux_remplissage'])->toEqualWithDelta(0.6, 0.0001)
        ->and($res['taux_non_honores'])->toEqualWithDelta(1 / 3, 0.001);

    expect($res['par_semaine'])->toHaveCount(2)
        ->and($res['par_semaine'][0])->toMatchArray([
            'semaine' => '2026-10-05', 'pris' => 4, 'honores' => 2, 'annules' => 1, 'reportes' => 0,
            'non_honores' => 1, 'creneaux_ouverts' => 5, 'creneaux_reserves' => 3,
        ])
        ->and($res['par_semaine'][1])->toMatchArray([
            'semaine' => '2026-10-12', 'pris' => 4, 'honores' => 2, 'annules' => 0, 'reportes' => 1,
            'non_honores' => 1, 'creneaux_ouverts' => 5, 'creneaux_reserves' => 3,
        ]);

    $parSpecialite = collect($res['par_specialite'])->keyBy('specialite');
    expect($parSpecialite->keys()->sort()->values()->all())->toBe(['Cardiologie', 'Médecine générale'])
        ->and($parSpecialite['Médecine générale'])->toMatchArray([
            'pris' => 5, 'honores' => 2, 'annules' => 1, 'reportes' => 1, 'non_honores' => 1,
            'creneaux_ouverts' => 6, 'creneaux_reserves' => 3,
        ])
        ->and($parSpecialite['Cardiologie'])->toMatchArray([
            'pris' => 3, 'honores' => 2, 'annules' => 0, 'reportes' => 0, 'non_honores' => 1,
            'creneaux_ouverts' => 4, 'creneaux_reserves' => 3,
        ]);
});

it('counts a move as a postponement, not a cancellation', function () {
    $p = $this->prendre;
    $ancien = $p('2026-10-05 08:00', 20, 'annule', $this->generaliste, $this->tunis);
    $p('2026-10-12 08:00', 20, 'confirme', $this->generaliste, $this->tunis, $ancien);

    $res = app(IndicateursActivite::class)->calculer(($this->periode)());

    expect($res['reportes'])->toBe(1)->and($res['annules'])->toBe(0);
});

it('excludes cancelled appointments from the fill rate but counts missed ones as booked', function () {
    $p = $this->prendre;
    $p('2026-10-05 08:00', 20, 'annule', $this->generaliste, $this->tunis);
    $p('2026-10-05 08:20', 20, 'non_honore', $this->generaliste, $this->tunis);

    $res = app(IndicateursActivite::class)->calculer(($this->periode)('2026-10-05', '2026-10-05'));

    expect($res['creneaux_ouverts'])->toBe(3)
        ->and($res['creneaux_reserves'])->toBe(1)
        ->and($res['taux_remplissage'])->toEqualWithDelta(1 / 3, 0.001);
});

it('does not count a confirmed appointment as honoured before it ends', function () {
    $p = $this->prendre;
    $p('2026-10-14 11:50', 20, 'confirme', $this->generaliste, $this->tunis); // se termine à 12 h 10
    $p('2026-10-14 11:30', 20, 'confirme', $this->cardiologue, $this->tunis);  // terminé à 11 h 50

    $res = app(IndicateursActivite::class)->calculer(($this->periode)());

    expect($res['pris'])->toBe(2)->and($res['honores'])->toBe(1);
});

it('returns null rates when nothing is open or nothing took place', function () {
    Disponibilite::query()->delete();

    $res = app(IndicateursActivite::class)->calculer(($this->periode)());

    expect($res['creneaux_ouverts'])->toBe(0)
        ->and($res['taux_remplissage'])->toBeNull()
        ->and($res['taux_non_honores'])->toBeNull()
        ->and($res['par_semaine'])->toHaveCount(2)
        ->and($res['par_specialite'])->toBe([]);
});

it('filters by clinic', function () {
    ($this->jeuDeDonnees)();

    $res = app(IndicateursActivite::class)->calculer(($this->periode)(), $this->sousse);

    expect($res)->toMatchArray(['pris' => 3, 'honores' => 2, 'non_honores' => 1, 'creneaux_ouverts' => 4, 'creneaux_reserves' => 3])
        ->and($res['taux_remplissage'])->toEqualWithDelta(0.75, 0.0001);
});

it('filters by clinic and period in Tunis time', function () {
    $p = $this->prendre;
    $p('2026-10-18 23:30', 20, 'confirme', $this->generaliste, $this->tunis); // dernier jour inclus, 22 h 30 UTC
    $p('2026-10-19 00:10', 20, 'confirme', $this->generaliste, $this->tunis); // lendemain à Tunis, encore le 18 en UTC
    $p('2026-10-12 00:10', 20, 'confirme', $this->generaliste, $this->tunis); // lundi à Tunis, dimanche en UTC
    $p('2026-10-11 23:30', 20, 'confirme', $this->generaliste, $this->tunis); // dimanche à Tunis

    $res = app(IndicateursActivite::class)->calculer(($this->periode)('2026-10-12', '2026-10-18'));

    expect($res['pris'])->toBe(2)
        ->and(collect($res['par_semaine'])->pluck('pris', 'semaine')->all())->toBe(['2026-10-12' => 2]);
});

it('shows the dashboard to the administrative staff', function () {
    ($this->jeuDeDonnees)();

    $this->actingAs($this->admin)
        ->get(route('administratif.supervision.index', ['du' => '2026-10-05', 'au' => '2026-10-18']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('administratif/supervision/index')
            ->where('filtres.du', '2026-10-05')
            ->where('filtres.au', '2026-10-18')
            ->where('filtres.clinique', null)
            ->where('indicateurs.pris', 8)
            ->where('indicateurs.reportes', 1)
            ->has('cliniques', 2));
});

it('defaults to the last 30 days', function () {
    $this->actingAs($this->admin)->get(route('administratif.supervision.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filtres.du', '2026-09-15')->where('filtres.au', '2026-10-14'));
});

it('rejects an inverted, over-long or impossible period', function (array $filtres) {
    $this->actingAs($this->admin)->get(route('administratif.supervision.index', $filtres))->assertStatus(422);
})->with([
    'fin avant début' => [['du' => '2026-10-10', 'au' => '2026-10-09']],
    'plus d’un an' => [['du' => '2025-10-10', 'au' => '2026-10-11']],
    'date inexistante' => [['du' => '2026-02-30', 'au' => '2026-03-05']],
    'mois 13' => [['du' => '2026-13-01', 'au' => '2026-13-05']],
    'format libre' => [['du' => 'demain', 'au' => '2026-10-10']],
    'tableau' => [['du' => ['2026-10-01'], 'au' => '2026-10-10']],
    'clinique inconnue' => [['clinique' => '999999']],
    'clinique illisible' => [['clinique' => 'abc']],
    'grain inconnu' => [['grain' => 'jour']],
]);

it('accepts a period of exactly one year', function () {
    $this->actingAs($this->admin)
        ->get(route('administratif.supervision.index', ['du' => '2025-10-10', 'au' => '2026-10-10']))
        ->assertOk();
});

it('exposes no name nor reason', function () {
    $patient = Patient::factory()->create(['first_name' => 'Zeineb', 'last_name' => 'Ouertani', 'record_number' => 'ML-424242']);
    $rdv = ($this->prendre)('2026-10-05 08:00', 20, 'confirme', $this->generaliste, $this->tunis, null, $patient);
    $rdv->update(['motif' => 'Douleur thoracique persistante']);

    $reponse = $this->actingAs($this->admin)
        ->get(route('administratif.supervision.index', ['du' => '2026-10-05', 'au' => '2026-10-18']))
        ->assertOk();

    $contenu = $reponse->getContent();
    expect($contenu)->not->toContain('Zeineb')
        ->and($contenu)->not->toContain('Ouertani')
        ->and($contenu)->not->toContain('ML-424242')
        ->and($contenu)->not->toContain('Douleur thoracique')
        ->and($contenu)->not->toContain($this->generaliste->user->name);
});

it('logs stats.viewed with the filters', function () {
    $this->actingAs($this->admin)->get(route('administratif.supervision.index', [
        'du' => '2026-10-05', 'au' => '2026-10-18', 'clinique' => $this->sousse->id,
    ]))->assertOk();

    $entree = AuditLog::where('action', 'stats.viewed')->sole();
    expect($entree->user_id)->toBe($this->admin->id)
        ->and($entree->context)->toEqual(['du' => '2026-10-05', 'au' => '2026-10-18', 'clinique_id' => $this->sousse->id]);
});

it('forbids the DSI, the practitioner and the patient', function () {
    $url = route('administratif.supervision.index');

    $this->actingAs(userWithRole(Role::Dsi))->get($url)->assertForbidden();
    $this->actingAs(praticienWithFiche(['Tunis']))->get($url)->assertForbidden();
    $this->actingAs(userWithRole(Role::Patient))->get($url)->assertForbidden();
    expect(AuditLog::where('action', 'stats.viewed')->exists())->toBeFalse();
});

it('forbids an administrative account stripped of the statistics permission', function () {
    SpatieRole::findByName('administratif')->revokePermissionTo('statistiques.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($this->admin->fresh())->get(route('administratif.supervision.index'))->assertForbidden();
});

it('lists open slots that the bookable slots exclude, over the whole period', function () {
    // Mardi 6 octobre, avant « maintenant » : réservé, donc absent de slots(), présent dans ouverts().
    ($this->prendre)('2026-10-06 09:00', 30, 'confirme', $this->cardiologue, $this->sousse);

    $res = app(IndicateursActivite::class)->calculer(($this->periode)('2026-10-06', '2026-10-06'));

    expect($res['creneaux_ouverts'])->toBe(2)->and($res['creneaux_reserves'])->toBe(1);
});
