<?php

namespace App\Http\Controllers\Agenda;

use App\Agenda\AgendaPresenter;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agenda\AgendaRequest;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agenda d'un praticien, en lecture seule, pour le personnel administratif (préparation de la
 * saisie des rendez-vous par le standard au sous-projet 3). Aucune écriture possible ici.
 */
class AgendaPraticienController extends Controller
{
    public function __invoke(AgendaRequest $request, AgendaPresenter $presenter): Response
    {
        $praticiens = User::role(Role::Praticien->value)
            ->whereHas('praticien')
            ->with('praticien')
            ->orderBy('name')
            ->get();

        $demande = $request->query('praticien');
        $selection = $demande === null
            ? $praticiens->first()
            : $praticiens->first(fn (User $user) => (string) $user->id === $demande);

        abort_if($demande !== null && $selection === null, 404);

        return Inertia::render('administratif/agendas/show', [
            'praticiens' => $praticiens->map(fn (User $user) => ['userId' => $user->id, 'nom' => $user->name])->values(),
            'selection' => $selection?->id,
            'agenda' => $selection?->praticien === null
                ? null
                : $presenter->for($selection->praticien, $request->vue(), $request->jour()),
        ]);
    }
}
