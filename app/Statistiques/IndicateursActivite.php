<?php

namespace App\Statistiques;

use App\Agenda\Slot;
use App\Agenda\SlotCalculator;
use App\Models\Clinique;
use App\Models\Praticien;
use App\Models\Specialite;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Indicateurs d'activité des cliniques (ADM-05, spec SP5 R10). Que des comptages : aucun identifiant de
 * patient, aucun nom, aucun motif ne sort de cette classe.
 *
 * Définitions, sur les rendez-vous dont le début tombe dans la période (dates de Tunis) :
 *  - pris : tous les rendez-vous, quel que soit leur statut ;
 *  - honorés : confirmés et terminés ; non honorés : statut `non_honore` ;
 *  - annulés : annulés sans rendez-vous de remplacement ; reportés : annulés puis remplacés (`remplace_id`) ;
 *  - réservés : confirmés ou non honorés (un rendez-vous annulé libère son créneau) ;
 *  - taux de remplissage : réservés ÷ créneaux ouverts ; taux de non-honorés : non honorés ÷ (honorés + non honorés).
 *    Les deux taux valent `null` quand leur dénominateur vaut 0.
 *
 * Limite : les créneaux ouverts viennent de la grille actuelle des disponibilités, qui n'a pas d'historique.
 * Pour une période passée, un horaire modifié depuis déforme donc le dénominateur (le taux peut dépasser 100 %).
 *
 * @phpstan-type Comptes array{pris: int, honores: int, annules: int, reportes: int, non_honores: int, creneaux_ouverts: int, creneaux_reserves: int, taux_remplissage: float|null}
 */
class IndicateursActivite
{
    public function __construct(private readonly SlotCalculator $creneaux) {}

    /**
     * @return array{
     *     pris: int, honores: int, annules: int, reportes: int, non_honores: int,
     *     creneaux_ouverts: int, creneaux_reserves: int, taux_remplissage: float|null, taux_non_honores: float|null,
     *     par_semaine: list<array<string, mixed>>, par_specialite: list<array<string, mixed>>
     * }
     */
    public function calculer(Periode $periode, ?Clinique $clinique = null): array
    {
        $total = self::vide();
        $semaines = [];
        $specialites = [];

        // Toutes les semaines de la période apparaissent, même sans activité : la courbe n'a pas de trou.
        for ($lundi = $periode->du->startOfWeek(); $lundi->lessThanOrEqualTo($periode->au); $lundi = $lundi->addWeek()) {
            $semaines[$lundi->toDateString()] = self::vide();
        }

        foreach ($this->comptesRendezVous($periode, $clinique) as $ligne) {
            self::ajouter($total, $ligne);
            self::ajouter($semaines[$ligne->semaine], $ligne);
            $specialites[$ligne->specialite_id] ??= self::vide();
            self::ajouter($specialites[$ligne->specialite_id], $ligne);
        }

        foreach ($this->creneauxOuverts($periode, $clinique) as $ouvert) {
            $total['creneaux_ouverts']++;
            $semaines[$ouvert['start']->startOfWeek()->toDateString()]['creneaux_ouverts']++;
            $specialites[$ouvert['specialite_id']] ??= self::vide();
            $specialites[$ouvert['specialite_id']]['creneaux_ouverts']++;
        }

        $libelles = Specialite::query()->whereKey(array_keys($specialites))->pluck('libelle', 'id');

        $parSpecialite = [];
        foreach ($specialites as $id => $comptes) {
            $parSpecialite[] = ['specialite' => (string) $libelles->get($id), ...self::finaliser($comptes)];
        }
        usort($parSpecialite, fn (array $a, array $b) => strcmp((string) $a['specialite'], (string) $b['specialite']));

        $parSemaine = [];
        foreach ($semaines as $lundi => $comptes) {
            $parSemaine[] = ['semaine' => (string) $lundi, ...self::finaliser($comptes)];
        }

        return [...self::finaliser($total), 'par_semaine' => $parSemaine, 'par_specialite' => $parSpecialite];
    }

    /**
     * Créneaux ouverts de la période (grille de `SlotCalculator::ouverts()`), avec leur spécialité.
     *
     * @return Collection<int, array{start: CarbonImmutable, clinique_id: int, specialite_id: int}>
     */
    public function creneauxOuverts(Periode $periode, ?Clinique $clinique = null): Collection
    {
        $praticiens = Praticien::query()->get(['id', 'specialite_id']);
        $specialites = $praticiens->pluck('specialite_id', 'id');

        return $this->creneaux
            ->ouverts($praticiens, $periode->debut(), $periode->finExclusive(), $clinique)
            ->map(fn (Slot $slot) => [
                'start' => $slot->start,
                'clinique_id' => $slot->cliniqueId,
                'specialite_id' => (int) $specialites->get($slot->praticienId),
            ]);
    }

    /**
     * Comptages des rendez-vous par semaine de Tunis et par spécialité.
     *
     * @return list<object{semaine: string, specialite_id: int, pris: int, honores: int, annules: int, reportes: int, non_honores: int, reserves: int}>
     */
    private function comptesRendezVous(Periode $periode, ?Clinique $clinique): array
    {
        $fuseau = (string) config('medlink.agenda.timezone');

        // Instants liés en UTC avec leur décalage : une date sans décalage serait lue comme UTC par PostgreSQL.
        $format = 'Y-m-d H:i:sP';

        /** @var list<object{semaine: string, specialite_id: int, pris: int, honores: int, annules: int, reportes: int, non_honores: int, reserves: int}> */
        return DB::select(
            "WITH base AS (
                SELECT r.statut, r.fin, p.specialite_id,
                       date_trunc('week', r.debut AT TIME ZONE '{$fuseau}') AS semaine,
                       EXISTS (SELECT 1 FROM rendez_vous n WHERE n.remplace_id = r.id) AS remplace
                FROM rendez_vous r
                JOIN praticiens p ON p.id = r.praticien_id
                WHERE r.debut >= ? AND r.debut < ?
                  AND (?::bigint IS NULL OR r.clinique_id = ?::bigint)
            )
            SELECT to_char(semaine, 'YYYY-MM-DD') AS semaine, specialite_id,
                   count(*)::int AS pris,
                   (count(*) FILTER (WHERE statut = 'confirme' AND fin <= ?))::int AS honores,
                   (count(*) FILTER (WHERE statut = 'annule' AND NOT remplace))::int AS annules,
                   (count(*) FILTER (WHERE statut = 'annule' AND remplace))::int AS reportes,
                   (count(*) FILTER (WHERE statut = 'non_honore'))::int AS non_honores,
                   (count(*) FILTER (WHERE statut IN ('confirme', 'non_honore')))::int AS reserves
            FROM base
            GROUP BY semaine, specialite_id",
            [
                $periode->debut()->utc()->format($format),
                $periode->finExclusive()->utc()->format($format),
                $clinique?->id,
                $clinique?->id,
                CarbonImmutable::now()->utc()->format($format),
            ],
        );
    }

    /** @return Comptes */
    private static function vide(): array
    {
        return [
            'pris' => 0, 'honores' => 0, 'annules' => 0, 'reportes' => 0, 'non_honores' => 0,
            'creneaux_ouverts' => 0, 'creneaux_reserves' => 0, 'taux_remplissage' => null,
        ];
    }

    /**
     * @param  Comptes  $comptes
     */
    private static function ajouter(array &$comptes, object $ligne): void
    {
        $comptes['pris'] += $ligne->pris;
        $comptes['honores'] += $ligne->honores;
        $comptes['annules'] += $ligne->annules;
        $comptes['reportes'] += $ligne->reportes;
        $comptes['non_honores'] += $ligne->non_honores;
        $comptes['creneaux_reserves'] += $ligne->reserves;
    }

    /**
     * @param  Comptes  $comptes
     * @return Comptes&array{taux_non_honores: float|null}
     */
    private static function finaliser(array $comptes): array
    {
        $comptes['taux_remplissage'] = self::taux($comptes['creneaux_reserves'], $comptes['creneaux_ouverts']);

        return [...$comptes, 'taux_non_honores' => self::taux($comptes['non_honores'], $comptes['honores'] + $comptes['non_honores'])];
    }

    public static function taux(int $numerateur, int $denominateur): ?float
    {
        return $denominateur === 0 ? null : round($numerateur / $denominateur, 4);
    }
}
