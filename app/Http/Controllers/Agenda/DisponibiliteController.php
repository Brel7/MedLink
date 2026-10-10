<?php

namespace App\Http\Controllers\Agenda;

use App\Agenda\ExclusionViolation;
use App\Audit\ModelChanges;
use App\Events\DisponibilitesModifiees;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agenda\DisponibiliteRequest;
use App\Models\Absence;
use App\Models\Disponibilite;
use App\Models\Praticien;
use App\Models\Trajet;
use App\RendezVous\ConflictDetector;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Semaine type du praticien connecté (PRA-03). */
class DisponibiliteController extends Controller
{
    public function index(Request $request, ConflictDetector $detector): Response
    {
        $fiche = $request->user()?->praticien;

        return Inertia::render('praticien/disponibilites', $fiche === null ? [
            'fiche' => false,
            'plages' => [],
            'cliniques' => [],
            'absences' => [],
            'dureeMinutes' => null,
            'conflits' => [],
        ] : [...$this->props($fiche), 'conflits' => $detector->bandeau($fiche)]);
    }

    public function store(DisponibiliteRequest $request): RedirectResponse
    {
        /** @var Praticien $fiche */
        $fiche = $request->praticien();

        $plage = $this->guardOverlap(fn () => Disponibilite::create([...$request->plage(), 'praticien_id' => $fiche->id]));

        audit()->record('disponibilite.created', $plage, context: $request->plage());

        return $this->saved($fiche, 'Plage ajoutée.');
    }

    public function update(DisponibiliteRequest $request, Disponibilite $disponibilite): RedirectResponse
    {
        $disponibilite->fill($request->plage());
        $changes = ModelChanges::of($disponibilite);
        $this->guardOverlap(fn () => tap($disponibilite)->save());

        if ($changes !== []) {
            audit()->record('disponibilite.updated', $disponibilite, context: ['changes' => $changes]);
        }

        return $this->saved($disponibilite->praticien, 'Plage modifiée.');
    }

    public function destroy(Disponibilite $disponibilite): RedirectResponse
    {
        Gate::authorize('delete', $disponibilite);

        $disponibilite->delete();
        audit()->record('disponibilite.deleted', $disponibilite, context: $disponibilite->only([
            'jour_semaine', 'clinique_id', 'debut_minutes', 'fin_minutes',
        ]));

        return $this->saved($disponibilite->praticien, 'Plage supprimée.');
    }

    /** @return array<string, mixed> */
    private function props(Praticien $fiche): array
    {
        $duree = $fiche->specialite->duree_minutes;
        $timezone = (string) config('medlink.agenda.timezone');

        $plages = $fiche->disponibilites()
            ->with('clinique')
            ->orderBy('jour_semaine')
            ->orderBy('debut_minutes')
            ->get();

        return [
            'fiche' => true,
            'dureeMinutes' => $duree,
            'plages' => $plages->map(fn (Disponibilite $plage) => [
                'id' => $plage->id,
                'jour' => $plage->jour_semaine,
                'debut' => $plage->debut(),
                'fin' => $plage->fin(),
                'cliniqueId' => $plage->clinique_id,
                'cliniqueNom' => $plage->clinique->nom,
                'cliniqueActive' => $plage->clinique->active,
                'couleur' => $plage->clinique->couleur,
                'nbCreneaux' => intdiv($plage->fin_minutes - $plage->debut_minutes, $duree),
                'alerteTrajet' => $this->travelAlert($plage, $plages),
            ]),
            'absences' => $fiche->absences()
                ->where('fin', '>', now()->utc())
                ->with('clinique')
                ->orderBy('debut')
                ->get()
                ->map(fn (Absence $absence) => [
                    'id' => $absence->id,
                    'debut' => $absence->debut->setTimezone($timezone)->toIso8601String(),
                    'fin' => $absence->fin->setTimezone($timezone)->toIso8601String(),
                    'cliniqueNom' => $absence->clinique?->nom,
                ]),
            'cliniques' => $fiche->cliniques()->where('active', true)->orderBy('nom')->get(['cliniques.id', 'nom', 'couleur'])
                ->map(fn ($clinique) => $clinique->only(['id', 'nom', 'couleur'])),
        ];
    }

    /**
     * Une plage enregistrée avant l'allongement d'un temps de trajet n'est pas supprimée : elle est
     * signalée au praticien (spec §9).
     *
     * @param  Collection<int, Disponibilite>  $plages
     */
    private function travelAlert(Disponibilite $plage, Collection $plages): ?string
    {
        foreach ($plages as $autre) {
            if ($autre->jour_semaine !== $plage->jour_semaine || $autre->clinique_id === $plage->clinique_id) {
                continue;
            }

            $trajet = Trajet::minutesEntre($plage->clinique_id, $autre->clinique_id);
            $ecart = max($autre->debut_minutes - $plage->fin_minutes, $plage->debut_minutes - $autre->fin_minutes);

            if ($ecart < $trajet) {
                return sprintf(
                    'Trajet trop court avec votre plage de %s (%s–%s) : prévoyez %s.',
                    $autre->clinique->nom,
                    $autre->debut(),
                    $autre->fin(),
                    Trajet::libelle($trajet),
                );
            }
        }

        return null;
    }

    /**
     * Filet de sécurité : la base refuse un chevauchement créé par une écriture concurrente,
     * que la validation n'a pas pu voir. On le présente comme une erreur de saisie, jamais une 500.
     *
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     */
    private function guardOverlap(Closure $write): mixed
    {
        try {
            // Transaction (savepoint) : un refus de la base n'interrompt pas la transaction englobante.
            return DB::transaction($write);
        } catch (QueryException $e) {
            if (! ExclusionViolation::isExclusion($e)) {
                throw $e;
            }

            throw ValidationException::withMessages(['debut' => ExclusionViolation::constraint($e) === 'disponibilites_trajet_minimum'
                ? 'Cette plage est trop proche d’une de vos plages dans une autre clinique.'
                : 'Cette plage chevauche une autre de vos plages.']);
        }
    }

    private function saved(Praticien $fiche, string $message): RedirectResponse
    {
        DisponibilitesModifiees::dispatch($fiche->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('praticien.disponibilites.index');
    }
}
