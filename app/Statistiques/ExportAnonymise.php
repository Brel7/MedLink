<?php

namespace App\Statistiques;

use App\Models\Clinique;
use Illuminate\Support\Facades\DB;

/**
 * Export statistique anonymisé (ADM-06, spec SP5 R11). Une ligne par clinique x spécialité x semaine (ou
 * mois). Une ligne qui concerne moins de `seuil_anonymat` patients distincts est retirée, sans ligne de
 * total : le pied du fichier dit seulement combien de lignes ont été retirées. Aucun identifiant, nom,
 * numéro de dossier ni motif n'est lu par cette classe.
 */
class ExportAnonymise
{
    public const COLONNES = ['clinique', 'specialite', 'periode', 'rendez_vous', 'annules', 'non_honores', 'taux_remplissage'];

    /** Premiers caractères qui feraient lire une cellule comme une formule par un tableur (plus tabulation et retour chariot). */
    private const DANGEREUX = ['=', '+', '-', '@', "\t", "\r"];

    public function __construct(private readonly IndicateursActivite $indicateurs) {}

    /**
     * @param  'semaine'|'mois'  $grain
     * @return array{lignes: list<array{clinique: string, specialite: string, periode: string, rendez_vous: int, annules: int, non_honores: int, taux_remplissage: float|null}>, retirees: int}
     */
    public function lignes(Periode $periode, ?Clinique $clinique, string $grain): array
    {
        $seuil = (int) config('medlink.statistiques.seuil_anonymat');
        $fuseau = (string) config('medlink.agenda.timezone');

        // Grain et fuseau viennent d'une liste fermée et de la configuration, jamais de la saisie.
        [$trunc, $format] = $grain === 'mois' ? ['month', 'YYYY-MM'] : ['week', 'YYYY-MM-DD'];
        $instant = 'Y-m-d H:i:sP';

        $groupes = DB::select(
            "WITH base AS (
                SELECT r.clinique_id, p.specialite_id, r.patient_id, r.statut,
                       to_char(date_trunc('{$trunc}', r.debut AT TIME ZONE '{$fuseau}'), '{$format}') AS periode,
                       EXISTS (SELECT 1 FROM rendez_vous n WHERE n.remplace_id = r.id) AS remplace
                FROM rendez_vous r
                JOIN praticiens p ON p.id = r.praticien_id
                WHERE r.debut >= ? AND r.debut < ?
                  AND (?::bigint IS NULL OR r.clinique_id = ?::bigint)
            )
            SELECT c.nom AS clinique, base.clinique_id, s.libelle AS specialite, base.specialite_id, base.periode,
                   count(*)::int AS rendez_vous,
                   count(DISTINCT base.patient_id)::int AS patients,
                   (count(*) FILTER (WHERE base.statut = 'annule' AND NOT base.remplace))::int AS annules,
                   (count(*) FILTER (WHERE base.statut = 'non_honore'))::int AS non_honores,
                   (count(*) FILTER (WHERE base.statut IN ('confirme', 'non_honore')))::int AS reserves
            FROM base
            JOIN cliniques c ON c.id = base.clinique_id
            JOIN specialites s ON s.id = base.specialite_id
            GROUP BY c.nom, base.clinique_id, s.libelle, base.specialite_id, base.periode
            ORDER BY base.periode, c.nom, s.libelle",
            [
                $periode->debut()->utc()->format($instant),
                $periode->finExclusive()->utc()->format($instant),
                $clinique?->id,
                $clinique?->id,
            ],
        );

        $ouverts = [];
        foreach ($this->indicateurs->creneauxOuverts($periode, $clinique) as $ouvert) {
            $cle = $ouvert['clinique_id'].'|'.$ouvert['specialite_id'].'|'
                .($grain === 'mois' ? $ouvert['start']->format('Y-m') : $ouvert['start']->startOfWeek()->toDateString());
            $ouverts[$cle] = ($ouverts[$cle] ?? 0) + 1;
        }

        $lignes = [];
        $retirees = 0;

        foreach ($groupes as $groupe) {
            if ($groupe->patients < $seuil) {
                $retirees++;

                continue;
            }

            $lignes[] = [
                'clinique' => (string) $groupe->clinique,
                'specialite' => (string) $groupe->specialite,
                'periode' => (string) $groupe->periode,
                'rendez_vous' => $groupe->rendez_vous,
                'annules' => $groupe->annules,
                'non_honores' => $groupe->non_honores,
                'taux_remplissage' => IndicateursActivite::taux(
                    $groupe->reserves,
                    $ouverts[$groupe->clinique_id.'|'.$groupe->specialite_id.'|'.$groupe->periode] ?? 0,
                ),
            ];
        }

        return ['lignes' => $lignes, 'retirees' => $retirees];
    }

    /**
     * Écrit le CSV : UTF-8 avec ordre des octets (Excel), séparateur « ; », puis le pied sur le nombre de lignes retirées.
     *
     * @param  resource  $sortie
     * @param  array{lignes: list<array<string, mixed>>, retirees: int}  $resultat
     */
    public function ecrire($sortie, array $resultat): void
    {
        fwrite($sortie, "\xEF\xBB\xBF");
        $this->ligne($sortie, self::COLONNES);

        foreach ($resultat['lignes'] as $ligne) {
            $taux = $ligne['taux_remplissage'];
            $this->ligne($sortie, [
                $ligne['clinique'], $ligne['specialite'], $ligne['periode'],
                $ligne['rendez_vous'], $ligne['annules'], $ligne['non_honores'],
                // Pourcentage à une décimale, virgule décimale comme les tableurs français ; vide si aucun créneau ouvert.
                is_float($taux) ? number_format($taux * 100, 1, ',', '') : null,
            ]);
        }

        fwrite($sortie, '# Lignes retirées (moins de '.(int) config('medlink.statistiques.seuil_anonymat').' patients) : '.$resultat['retirees']."\n");
    }

    /**
     * Cellule sûre pour un tableur : une valeur qui commence par =, +, - ou @ (ou une tabulation, un retour
     * chariot) est préfixée d'une apostrophe, pour ne jamais être exécutée comme une formule.
     */
    public static function cellule(string|int|float|null $valeur): string
    {
        $texte = (string) $valeur;

        return $texte !== '' && in_array($texte[0], self::DANGEREUX, true) ? "'".$texte : $texte;
    }

    /**
     * @param  resource  $sortie
     * @param  list<string|int|float|null>  $cellules
     */
    private function ligne($sortie, array $cellules): void
    {
        fputcsv($sortie, array_map(self::cellule(...), $cellules), ';', '"', '');
    }
}
