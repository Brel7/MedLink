<?php

namespace App\Alertes;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Alerte;
use App\Models\RegleAlerte;
use App\Models\User;
use App\Notifications\Securite\AlerteSecurite;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Analyse du journal d'audit (DSI-03) : applique chaque règle active, enregistre les alertes nouvelles
 * (une seule par règle, cible et fenêtre), les journalise (`alert.raised`) et prévient les DSI actifs par email.
 */
class AnalyseurAlertes
{
    /** @var list<Regle> */
    private array $regles;

    public function __construct(RafaleDossiers $rafale, EchecsConnexion $echecs, ConnexionInhabituelle $inhabituelle)
    {
        $this->regles = [$rafale, $echecs, $inhabituelle];
    }

    /** @return int Nombre d'alertes créées. */
    public function analyser(CarbonImmutable $maintenant): int
    {
        $reglages = RegleAlerte::query()->where('active', true)->get()->keyBy('code');
        $nouvelles = [];

        foreach ($this->regles as $regle) {
            $reglage = $reglages->get($regle->code());

            if ($reglage === null) {
                continue;
            }

            foreach ($regle->evaluer($reglage, $maintenant) as $constat) {
                $alerte = $this->enregistrer($regle->code(), $constat, $maintenant);

                if ($alerte !== null) {
                    $nouvelles[] = $alerte;
                }
            }
        }

        if ($nouvelles !== []) {
            $this->prevenir($nouvelles);
        }

        return count($nouvelles);
    }

    /** `insertOrIgnore` sur l'unicité (règle, cible, fenêtre) : une alerte déjà relevée n'est pas recréée. */
    private function enregistrer(string $code, Constat $constat, CarbonImmutable $maintenant): ?Alerte
    {
        $debut = $constat->fenetreDebut->utc()->startOfSecond()->toDateTimeString();

        $creees = DB::table('alertes')->insertOrIgnore([
            'regle_code' => $code,
            'user_id' => $constat->userId,
            'ip' => $constat->ip,
            'cible' => $constat->cible,
            'fenetre_debut' => $debut,
            'details' => json_encode($constat->details, JSON_THROW_ON_ERROR),
            'detectee_le' => $maintenant->utc()->toDateTimeString(),
        ]);

        if ($creees === 0) {
            return null;
        }

        $alerte = Alerte::query()
            ->where('regle_code', $code)
            ->where('cible', $constat->cible)
            ->where('fenetre_debut', $debut)
            ->firstOrFail();

        // Identifiants et compteurs seulement (le contexte du journal ne reçoit aucune donnée médicale).
        audit()->record('alert.raised', $alerte, context: [
            'regle' => $code,
            'cible' => $constat->cible,
            'user_id' => $constat->userId,
            'ip' => $constat->ip,
            ...$constat->details,
        ]);

        return $alerte;
    }

    /** @param  list<Alerte>  $alertes */
    private function prevenir(array $alertes): void
    {
        $dsi = User::query()
            ->role(Role::Dsi->value)
            ->where('status', UserStatus::Active->value)
            ->get();

        if ($dsi->isEmpty()) {
            return;
        }

        foreach ($alertes as $alerte) {
            Notification::send($dsi, new AlerteSecurite($alerte));
        }
    }
}
