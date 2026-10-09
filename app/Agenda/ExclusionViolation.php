<?php

namespace App\Agenda;

use Illuminate\Database\QueryException;

/**
 * Reconnaît le refus d'une contrainte d'exclusion PostgreSQL (SQLSTATE 23P01) : deux écritures
 * concurrentes ont créé un chevauchement que la validation applicative n'a pas pu voir.
 */
final class ExclusionViolation
{
    public static function isExclusion(QueryException $e): bool
    {
        return (string) $e->getCode() === '23P01';
    }

    /** Nom de la contrainte refusée, lu dans le message de PostgreSQL. */
    public static function constraint(QueryException $e): ?string
    {
        return preg_match('/constraint "([^"]+)"/', $e->getMessage(), $m) === 1 ? $m[1] : null;
    }
}
