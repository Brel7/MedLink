<?php

namespace App\Http\Controllers\Referentiel;

use App\Enums\Role;
use App\Events\DisponibilitesModifiees;
use App\Http\Controllers\Controller;
use App\Http\Requests\Referentiel\PraticienRequest;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Praticien;
use App\Models\Specialite;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fiches praticiens (ADM-03) : spécialité et cliniques d'exercice d'un compte de rôle praticien.
 * Les comptes eux-mêmes sont créés ailleurs (seeders, puis ADM-02 au sous-projet 5).
 */
class PraticienController extends Controller
{
    public function index(Request $request): Response
    {
        $clinique = $request->integer('clinique') ?: null;

        $praticiens = User::role(Role::Praticien->value)
            ->with('praticien.specialite', 'praticien.cliniques')
            ->when($clinique, fn ($query) => $query->whereHas(
                'praticien.cliniques',
                fn ($cliniques) => $cliniques->whereKey($clinique),
            ))
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'userId' => $user->id,
                'nom' => $user->name,
                'specialite' => $user->praticien?->specialite->libelle,
                'cliniques' => $user->praticien?->cliniques->sortBy('nom')->pluck('nom')->values()->all() ?? [],
                'aCompleter' => $user->praticien === null,
            ]);

        return Inertia::render('administratif/referentiel/praticiens/index', [
            'praticiens' => $praticiens,
            'cliniques' => Clinique::orderBy('nom')->get(['id', 'nom']),
            'filtre' => $clinique,
        ]);
    }

    public function edit(User $user): Response
    {
        abort_unless($user->hasRole(Role::Praticien->value), 404);
        $fiche = $user->praticien;

        return Inertia::render('administratif/referentiel/praticiens/edit', [
            'praticien' => [
                'userId' => $user->id,
                'nom' => $user->name,
                'email' => $user->email,
                'specialiteId' => $fiche?->specialite_id,
                'cliniques' => $fiche?->cliniques()->orderBy('cliniques.id')->pluck('cliniques.id')->all() ?? [],
            ],
            'specialites' => Specialite::orderBy('libelle')->get(['id', 'libelle', 'duree_minutes', 'active']),
            'cliniques' => Clinique::orderBy('nom')->get(['id', 'nom', 'couleur', 'active']),
        ]);
    }

    public function update(PraticienRequest $request, User $user): RedirectResponse
    {
        abort_unless($user->hasRole(Role::Praticien->value), 404);

        $fiche = $user->praticien;
        $nouvelles = $request->cliniqueIds();
        $specialiteId = (int) $request->validated('specialite_id');

        if ($fiche === null) {
            $fiche = DB::transaction(function () use ($user, $specialiteId, $nouvelles) {
                $fiche = Praticien::create(['user_id' => $user->id, 'specialite_id' => $specialiteId]);
                $fiche->cliniques()->attach($nouvelles);

                return $fiche;
            });

            audit()->record('referentiel.praticien.created', $fiche, context: [
                'specialite_id' => $specialiteId,
                'cliniques' => $nouvelles,
            ]);

            return $this->saved($user);
        }

        $anciennes = $fiche->cliniques()->orderBy('cliniques.id')->pluck('cliniques.id')->map(fn ($id) => (int) $id)->all();
        $this->ensureNoRangeLeftIn($fiche, array_diff($anciennes, $nouvelles));

        $changes = [];
        if ($fiche->specialite_id !== $specialiteId) {
            $changes['specialite_id'] = [$fiche->specialite_id, $specialiteId];
        }
        if ($anciennes !== $nouvelles) {
            $changes['cliniques'] = [$anciennes, $nouvelles];
        }

        try {
            DB::transaction(function () use ($fiche, $specialiteId, $nouvelles) {
                $fiche->update(['specialite_id' => $specialiteId]);
                $fiche->cliniques()->sync($nouvelles);
            });
        } catch (QueryException $e) {
            // Une plage a pu être ajoutée entre la vérification et la mise à jour : la base refuse.
            if (! in_array($e->getCode(), ['23001', '23503'], true)) {
                throw $e;
            }

            throw ValidationException::withMessages([
                'cliniques' => 'Supprimez d’abord les plages de ce praticien dans les cliniques retirées.',
            ]);
        }

        if ($changes !== []) {
            audit()->record('referentiel.praticien.updated', $fiche, context: ['changes' => $changes]);
            // PRA-03 : clinique retirée ou spécialité changée, ses rendez-vous sont revérifiés.
            DisponibilitesModifiees::dispatch($fiche->id);
        }

        return $this->saved($user);
    }

    /** @param  array<int, int>  $retirees */
    private function ensureNoRangeLeftIn(Praticien $fiche, array $retirees): void
    {
        $occupee = Disponibilite::where('praticien_id', $fiche->id)
            ->whereIn('clinique_id', $retirees)
            ->with('clinique')
            ->first();

        if ($occupee !== null) {
            throw ValidationException::withMessages([
                'cliniques' => "Supprimez d’abord les plages de ce praticien à {$occupee->clinique->nom}.",
            ]);
        }
    }

    private function saved(User $user): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fiche praticien enregistrée.']);

        return to_route('administratif.referentiel.praticiens.edit', $user);
    }
}
