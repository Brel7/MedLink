<?php

namespace App\Http\Controllers\Dsi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exploitation\MaintenanceRequest;
use App\Models\Maintenance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Maintenance annoncée (SEC-09, R12) : le DSI programme ou annule une maintenance, le bandeau suit. */
class MaintenanceController extends Controller
{
    public function index(): Response
    {
        $maintenances = Maintenance::annoncees()
            ->orderBy('debut')
            ->get()
            ->map(fn (Maintenance $maintenance) => ['id' => $maintenance->id, ...$maintenance->pourAffichage()]);

        return Inertia::render('dsi/maintenance/index', [
            'maintenances' => $maintenances,
            'preavisHeures' => (int) config('medlink.maintenance.preavis_heures'),
            'messageMax' => (int) config('medlink.maintenance.message_max'),
        ]);
    }

    public function store(MaintenanceRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $maintenance = new Maintenance([
                'debut' => $request->debutUtc(),
                'fin' => $request->finUtc(),
                'message' => $request->validated('message'),
                'annoncee_par_user_id' => $request->user()->id,
            ]);
            // Même instant que le contrôle du préavis : la contrainte de la base ne peut pas échouer d'un cheveu.
            $maintenance->forceFill(['created_at' => $request->annonceLe()])->save();

            audit()->record('maintenance.scheduled', $maintenance, context: ['maintenance_id' => $maintenance->id]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Maintenance annoncée. Le bandeau est affiché dès maintenant.']);

        return back();
    }

    public function cancel(Request $request, Maintenance $maintenance): RedirectResponse
    {
        DB::transaction(function () use ($request, $maintenance) {
            // Mise à jour atomique : une maintenance déjà annulée ou terminée n'est plus annulable (404).
            $annulees = Maintenance::annoncees()->whereKey($maintenance->id)->update([
                'annulee_le' => now(),
                'annulee_par_user_id' => $request->user()->id,
            ]);

            abort_if($annulees === 0, 404);

            audit()->record('maintenance.cancelled', $maintenance, context: ['maintenance_id' => $maintenance->id]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Maintenance annulée. Le bandeau a disparu.']);

        return back();
    }
}
