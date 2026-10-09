<?php

namespace App\Enums;

enum UserStatus: string
{
    /** Compte créé, adresse email non encore vérifiée. */
    case Pending = 'pending';
    case Active = 'active';
    /** Compte désactivé, jamais supprimé (RG-07). */
    case Disabled = 'disabled';
}
