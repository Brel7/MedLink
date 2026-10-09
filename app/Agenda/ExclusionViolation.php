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
}
