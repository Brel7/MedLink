<?php

namespace App\Listeners;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Events\Verified;

/** Un compte patient devient actif quand son adresse email est vérifiée. */
class ActivateUserOnEmailVerified
{
    public function handle(Verified $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        if ($user->status === UserStatus::Pending) {
            $user->update(['status' => UserStatus::Active]);
        }

        audit()->record('account.email_verified', $user);
    }
}
