<?php

namespace App\Console\Commands;

use App\Enums\UserStatus;
use App\Models\RendezVous;
use App\Notifications\RendezVous\RappelRendezVous;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

#[Signature('rendez-vous:rappels')]
#[Description('Envoie le rappel des rendez-vous qui commencent dans les prochaines 24 h (PAT-09, RG-04)')]
class EnvoyerRappels extends Command
{
    public function handle(): int
    {
        $now = CarbonImmutable::now();
        $heures = (int) config('medlink.rendez_vous.rappel_heures');

        // Sélection et marquage dans la même transaction, sur des lignes verrouillées : une exécution
        // concurrente les saute, les suivantes ne les revoient plus. Un rendez-vous reçoit au plus un rappel.
        $rendezVous = DB::transaction(function () use ($now, $heures) {
            $ids = RendezVous::query()
                ->confirmes()
                ->whereNull('rappel_envoye_le')
                ->where('debut', '>', $now->utc())
                ->where('debut', '<=', $now->addHours($heures)->utc())
                // Réservé moins de 24 h avant son début : la confirmation tient lieu de rappel.
                ->whereRaw('rendez_vous.created_at <= rendez_vous.debut - make_interval(hours => ?)', [$heures])
                ->whereHas('patient.user', fn (Builder $compte) => $compte
                    ->where('status', UserStatus::Active)
                    ->where('rappels_actifs', true))
                ->lock('for update skip locked')
                ->pluck('id');

            RendezVous::query()->whereKey($ids)->update(['rappel_envoye_le' => $now->utc()]);

            return RendezVous::query()->with(['clinique', 'patient.user'])->findMany($ids);
        });

        foreach ($rendezVous as $rdv) {
            $rdv->patient->user?->notify(new RappelRendezVous($rdv));
        }

        $this->info($rendezVous->count().' rappel(s) envoyé(s).');

        return self::SUCCESS;
    }
}
