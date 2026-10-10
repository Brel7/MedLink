<?php

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\AuditLog;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Patient;
use App\Models\RendezVous;
use App\Models\Specialite;
use App\Statistiques\ExportAnonymise;
use App\Statistiques\Periode;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ADM-06, spec SP5 R11 : export CSV anonymisé. « Maintenant » = mercredi 14 octobre 2026 à 12 h (Tunis).
 * Tunis, médecine générale : créneaux de 20 min, lundis de 8 h à 10 h (6 par lundi).
 */
beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-14 12:00', 'Africa/Tunis'));

    $this->admin = userWithRole(Role::Administratif);
    $this->tunis = Clinique::firstOrCreate(['nom' => 'Tunis'], ['ville' => 'Tunis', 'couleur' => '#1F6F8B']);
    $this->sousse = Clinique::firstOrCreate(['nom' => 'Sousse'], ['ville' => 'Sousse', 'couleur' => '#8B5E1F']);
    $this->generaliste = praticienWithFiche(['Tunis'], 'Médecine générale', 20)->praticien;
    $this->cardiologue = praticienWithFiche(['Sousse'], 'Cardiologie', 30)->praticien;

    Disponibilite::create(['praticien_id' => $this->generaliste->id, 'clinique_id' => $this->tunis->id, 'jour_semaine' => 1, 'debut_minutes' => 480, 'fin_minutes' => 600]);
    Disponibilite::create(['praticien_id' => $this->cardiologue->id, 'clinique_id' => $this->sousse->id, 'jour_semaine' => 2, 'debut_minutes' => 540, 'fin_minutes' => 720]);

    $this->prendre = function (string $debut, int $minutes, $fiche, Clinique $clinique, ?Patient $patient = null, string $statut = 'confirme'): RendezVous {
        $debut = CarbonImmutable::parse($debut, 'Africa/Tunis');
        $rdv = RendezVous::factory()->create([
            'patient_id' => ($patient ?? Patient::factory()->create())->id,
            'praticien_id' => $fiche->id,
            'clinique_id' => $clinique->id,
            'debut' => $debut,
            'fin' => $debut->addMinutes($minutes),
        ]);

        if ($statut === 'annule') {
            $rdv->update(['statut' => StatutRendezVous::Annule, 'annule_par' => Role::Patient, 'annule_le' => now()]);
        } elseif ($statut === 'non_honore') {
            $rdv->update(['statut' => StatutRendezVous::NonHonore]);
        }

        return $rdv;
    };

    // Lundi 5 octobre, Tunis : 5 patients distincts (1 annulé, 1 non honoré). Lundi 12 : 4 patients.
    // Mardi 6, Sousse : un seul patient, 6 rendez-vous.
    $this->jeuDeDonnees = function () {
        $p = $this->prendre;
        $p('2026-10-05 08:00', 20, $this->generaliste, $this->tunis);
        $p('2026-10-05 08:20', 20, $this->generaliste, $this->tunis, null, 'non_honore');
        $p('2026-10-05 08:40', 20, $this->generaliste, $this->tunis, null, 'annule');
        $p('2026-10-05 09:00', 20, $this->generaliste, $this->tunis);
        $p('2026-10-05 09:20', 20, $this->generaliste, $this->tunis);
        foreach (['08:00', '08:20', '08:40', '09:00'] as $heure) {
            $p("2026-10-12 {$heure}", 20, $this->generaliste, $this->tunis);
        }
        $seul = Patient::factory()->create();
        foreach (['09:00', '09:30', '10:00', '10:30', '11:00', '11:30'] as $heure) {
            $p("2026-10-06 {$heure}", 30, $this->cardiologue, $this->sousse, $seul);
        }
    };

    $this->periode = fn (string $du = '2026-10-05', string $au = '2026-10-18') => new Periode(
        CarbonImmutable::parse($du, 'Africa/Tunis'),
        CarbonImmutable::parse($au, 'Africa/Tunis'),
    );

    // Contenu du CSV : sans l'ordre des octets, séparé en lignes (la dernière est le pied).
    $this->lire = function (string $contenu): array {
        $contenu = ltrim($contenu, "\xEF\xBB\xBF");

        return array_values(array_filter(explode("\n", $contenu), fn (string $ligne) => $ligne !== ''));
    };
    $this->cellules = fn (string $ligne): array => str_getcsv($ligne, ';', '"', '');
});

it('removes rows with fewer than 5 distinct patients', function () {
    ($this->jeuDeDonnees)();

    $res = app(ExportAnonymise::class)->lignes(($this->periode)(), null, 'semaine');

    // 5 patients (lundi 5) : gardée ; 4 patients (lundi 12) : retirée ; 6 rendez-vous d'un même patient : retirée.
    expect($res['retirees'])->toBe(2)
        ->and($res['lignes'])->toHaveCount(1)
        ->and($res['lignes'][0])->toMatchArray([
            'clinique' => 'Tunis', 'specialite' => 'Médecine générale', 'periode' => '2026-10-05',
            'rendez_vous' => 5, 'annules' => 1, 'non_honores' => 1,
        ])
        ->and($res['lignes'][0]['taux_remplissage'])->toEqualWithDelta(4 / 6, 0.0001);
});

it('keeps a row at exactly five patients and drops it at four', function () {
    $p = $this->prendre;
    foreach (['08:00', '08:20', '08:40', '09:00', '09:20'] as $heure) {
        $p("2026-10-05 {$heure}", 20, $this->generaliste, $this->tunis);
    }
    foreach (['08:00', '08:20', '08:40', '09:00'] as $heure) {
        $p("2026-10-12 {$heure}", 20, $this->generaliste, $this->tunis);
    }

    $res = app(ExportAnonymise::class)->lignes(($this->periode)(), null, 'semaine');

    expect(array_column($res['lignes'], 'periode'))->toBe(['2026-10-05'])->and($res['retirees'])->toBe(1);
});

it('groups by month on request, which pools the weeks', function () {
    ($this->jeuDeDonnees)();

    $res = app(ExportAnonymise::class)->lignes(($this->periode)(), null, 'mois');

    expect($res['lignes'])->toHaveCount(1)
        ->and($res['lignes'][0])->toMatchArray(['clinique' => 'Tunis', 'periode' => '2026-10', 'rendez_vous' => 9])
        ->and($res['retirees'])->toBe(1);
});

it('filters by clinic', function () {
    ($this->jeuDeDonnees)();

    $res = app(ExportAnonymise::class)->lignes(($this->periode)(), $this->sousse, 'semaine');

    expect($res['lignes'])->toBe([])->and($res['retirees'])->toBe(1);
});

it('has no total row and states how many rows were removed', function () {
    ($this->jeuDeDonnees)();

    $reponse = $this->actingAs($this->admin)
        ->get(route('administratif.supervision.export', ['du' => '2026-10-05', 'au' => '2026-10-18']))
        ->assertOk();
    $lignes = ($this->lire)($reponse->streamedContent());

    expect($lignes)->toHaveCount(3)
        ->and(($this->cellules)($lignes[0]))->toBe(['clinique', 'specialite', 'periode', 'rendez_vous', 'annules', 'non_honores', 'taux_remplissage'])
        ->and(($this->cellules)($lignes[1]))->toBe(['Tunis', 'Médecine générale', '2026-10-05', '5', '1', '1', '66,7'])
        ->and($lignes[2])->toBe('# Lignes retirées (moins de 5 patients) : 2')
        ->and(strtolower(implode('|', $lignes)))->not->toContain('total');
});

it('sends a UTF-8 CSV with a byte order mark, as a named download', function () {
    $reponse = $this->actingAs($this->admin)
        ->get(route('administratif.supervision.export', ['du' => '2026-10-05', 'au' => '2026-10-18']))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    expect($reponse->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($reponse->headers->get('Content-Disposition'))->toContain('medlink-statistiques-2026-10-05-2026-10-18.csv')
        ->and($reponse->headers->get('Cache-Control'))->toContain('no-store')
        ->and($reponse->baseResponse)->toBeInstanceOf(StreamedResponse::class)
        ->and(str_starts_with($reponse->streamedContent(), "\xEF\xBB\xBF"))->toBeTrue()
        ->and(($this->lire)($reponse->streamedContent()))->toHaveCount(2); // en-tête et pied, rien à publier
});

it('neutralises formula-like cells', function () {
    $specialite = Specialite::query()->where('libelle', 'Médecine générale')->sole();
    $specialite->update(['libelle' => '=HYPERLINK("http://exemple.test";"cliquez")']);
    $p = $this->prendre;
    foreach (['08:00', '08:20', '08:40', '09:00', '09:20'] as $heure) {
        $p("2026-10-05 {$heure}", 20, $this->generaliste, $this->tunis);
    }

    $reponse = $this->actingAs($this->admin)
        ->get(route('administratif.supervision.export', ['du' => '2026-10-05', 'au' => '2026-10-18']))
        ->assertOk();
    $lignes = ($this->lire)($reponse->streamedContent());

    expect(($this->cellules)($lignes[1])[1])->toBe('\'=HYPERLINK("http://exemple.test";"cliquez")');
});

it('prefixes every dangerous leading character and leaves the rest alone', function (mixed $valeur, string $attendu) {
    expect(ExportAnonymise::cellule($valeur))->toBe($attendu);
})->with([
    ['=1+1', "'=1+1"],
    ['+33', "'+33"],
    ['-2', "'-2"],
    ['@SUM(A1)', "'@SUM(A1)"],
    ["\t=1", "'\t=1"],
    ["\r=1", "'\r=1"],
    ['Cardiologie', 'Cardiologie'],
    ['a=b', 'a=b'],
    ['', ''],
    [null, ''],
    [12, '12'],
    [0.5, '0.5'],
]);

it('contains no name, no record number, no reason', function () {
    $patient = Patient::factory()->create(['first_name' => 'Zeineb', 'last_name' => 'Ouertani', 'record_number' => 'ML-424242']);
    ($this->prendre)('2026-10-07 08:00', 20, $this->generaliste, $this->tunis, $patient)->update(['motif' => 'Douleur thoracique persistante']);
    ($this->jeuDeDonnees)();

    $contenu = $this->actingAs($this->admin)
        ->get(route('administratif.supervision.export', ['du' => '2026-10-05', 'au' => '2026-10-18', 'grain' => 'mois']))
        ->assertOk()
        ->streamedContent();

    expect($contenu)->not->toContain('Zeineb')
        ->and($contenu)->not->toContain('Ouertani')
        ->and($contenu)->not->toContain('ML-')
        ->and($contenu)->not->toContain('Douleur')
        ->and($contenu)->not->toContain($this->generaliste->user->name)
        ->and($contenu)->not->toContain($this->generaliste->user->email);
});

it('logs stats.exported with the filters', function () {
    ($this->jeuDeDonnees)();

    $this->actingAs($this->admin)
        ->get(route('administratif.supervision.export', ['du' => '2026-10-05', 'au' => '2026-10-18', 'clinique' => $this->tunis->id, 'grain' => 'mois']))
        ->assertOk()
        ->streamedContent();

    $entree = AuditLog::where('action', 'stats.exported')->sole();
    expect($entree->user_id)->toBe($this->admin->id)
        ->and($entree->context)->toEqual([
            'du' => '2026-10-05', 'au' => '2026-10-18', 'clinique_id' => $this->tunis->id,
            'grain' => 'mois', 'lignes' => 1, 'retirees' => 0,
        ]);
});

it('defaults to weekly grain', function () {
    $this->actingAs($this->admin)->get(route('administratif.supervision.export', ['du' => '2026-10-05', 'au' => '2026-10-18']))->assertOk();

    expect(AuditLog::where('action', 'stats.exported')->sole()->context['grain'])->toBe('semaine');
});

it('rejects an invalid period without exporting or logging', function (array $filtres) {
    $this->actingAs($this->admin)->get(route('administratif.supervision.export', $filtres))->assertStatus(422);

    expect(AuditLog::where('action', 'stats.exported')->exists())->toBeFalse();
})->with([
    'fin avant début' => [['du' => '2026-10-10', 'au' => '2026-10-09']],
    'plus d’un an' => [['du' => '2025-10-10', 'au' => '2026-10-11']],
    'date inexistante' => [['du' => '2026-02-30', 'au' => '2026-03-05']],
    'grain inconnu' => [['du' => '2026-10-01', 'au' => '2026-10-05', 'grain' => 'jour']],
]);

it('rate-limits exports', function () {
    $url = route('administratif.supervision.export', ['du' => '2026-10-05', 'au' => '2026-10-18']);

    foreach (range(1, 5) as $essai) {
        $this->actingAs($this->admin)->get($url)->assertOk()->streamedContent();
    }

    $this->actingAs($this->admin)->get($url)->assertStatus(429);
});

it('forbids the DSI, the practitioner and the patient', function () {
    $url = route('administratif.supervision.export');

    $this->actingAs(userWithRole(Role::Dsi))->get($url)->assertForbidden();
    $this->actingAs(praticienWithFiche(['Tunis']))->get($url)->assertForbidden();
    $this->actingAs(userWithRole(Role::Patient))->get($url)->assertForbidden();
    expect(AuditLog::where('action', 'stats.exported')->exists())->toBeFalse();
});
