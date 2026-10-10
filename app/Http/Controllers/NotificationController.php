<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/** Alertes dans le portail (PRA-07, PRA-03) : seulement celles de l'utilisateur connecté. */
class NotificationController extends Controller
{
    public const LIMITE = 20;

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json($user->notifications()
            ->latest()
            ->limit(self::LIMITE)
            ->get()
            ->map(fn (DatabaseNotification $notification) => [
                'id' => $notification->id,
                'data' => $notification->data,
                'lue' => $notification->read_at !== null,
                'date' => $notification->created_at?->toIso8601String(),
            ]));
    }

    public function read(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
