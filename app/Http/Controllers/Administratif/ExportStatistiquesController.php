<?php

namespace App\Http\Controllers\Administratif;

use App\Http\Controllers\Controller;
use App\Http\Requests\Statistiques\PeriodeRequest;
use App\Statistiques\ExportAnonymise;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Export CSV des statistiques anonymisées (ADM-06). Les lignes de moins de 5 patients sont retirées avant
 * toute écriture ; l'export est journalisé avec ses filtres et le nombre de lignes retirées.
 */
class ExportStatistiquesController extends Controller
{
    public function __construct(private readonly ExportAnonymise $export) {}

    public function __invoke(PeriodeRequest $request): StreamedResponse
    {
        $periode = $request->periode();
        $clinique = $request->clinique();
        $grain = $request->grain();

        $resultat = $this->export->lignes($periode, $clinique, $grain);

        audit()->record('stats.exported', context: [
            'du' => $periode->du->toDateString(),
            'au' => $periode->au->toDateString(),
            'clinique_id' => $clinique?->id,
            'grain' => $grain,
            'lignes' => count($resultat['lignes']),
            'retirees' => $resultat['retirees'],
        ]);

        return response()->streamDownload(
            function () use ($resultat) {
                $sortie = fopen('php://output', 'w') ?: throw new RuntimeException('Flux de sortie indisponible.');
                $this->export->ecrire($sortie, $resultat);
                fclose($sortie);
            },
            'medlink-statistiques-'.$periode->du->toDateString().'-'.$periode->au->toDateString().'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store'],
        );
    }
}
