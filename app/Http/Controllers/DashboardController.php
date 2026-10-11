<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Document;
use App\Models\Patient;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Tableau de bord d'accueil de chaque espace de rôle. */
class DashboardController extends Controller
{
    /** /dashboard renvoie vers l'espace du rôle de l'utilisateur ; sans rôle, vers la page d'attente. */
    public function redirect(Request $request): RedirectResponse
    {
        $role = $request->user()?->primaryRole();

        if ($role === null) {
            return to_route('compte.en-attente');
        }

        return to_route($role->homeRoute());
    }

    public function show(Request $request, Role $role): Response
    {
        $patient = $role === Role::Patient ? $request->user()?->patient : null;
        $prochain = $patient?->rendezVous()->confirmes()->futurs()->with('clinique', 'praticien.user')->orderBy('debut')->first();

        return Inertia::render("{$role->value}/dashboard", [
            'displayName' => (string) $request->user()?->name,
            ...($role === Role::Patient ? ['prochainRendezVous' => $prochain === null ? null : [
                'id' => $prochain->id,
                'debut' => $prochain->debut->setTimezone((string) config('medlink.agenda.timezone'))->toIso8601String(),
                'cliniqueNom' => $prochain->clinique->nom,
                'praticienNom' => $prochain->praticien->user->name,
            ], 'nouveauxDocuments' => $this->nouveauxDocuments($request, $patient)] : []),
        ]);
    }

    /** Documents publiés que le patient n'a pas encore téléchargés (d'après le journal des téléchargements). */
    private function nouveauxDocuments(Request $request, ?Patient $patient): int
    {
        if ($patient === null) {
            return 0;
        }

        return Document::query()->publies()
            ->where('patient_id', $patient->id)
            ->whereNotExists(fn (Builder $query) => $query->from('audit_logs')
                ->where('action', 'document.downloaded')
                ->where('user_id', $request->user()?->id)
                ->where('subject_type', (new Document)->getMorphClass())
                ->whereRaw('audit_logs.subject_id = documents.id::text'))
            ->count();
    }
}
