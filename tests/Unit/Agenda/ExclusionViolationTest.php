<?php

use App\Agenda\ExclusionViolation;
use Illuminate\Database\QueryException;

function queryException(string $sqlState): QueryException
{
    $pdo = new PDOException("SQLSTATE[{$sqlState}]: violation");
    $pdo->errorInfo = [$sqlState, 7, 'violation'];
    (new ReflectionProperty(Exception::class, 'code'))->setValue($pdo, $sqlState);

    return new QueryException('pgsql', 'insert into disponibilites', [], $pdo);
}

it('recognises an exclusion constraint violation', function () {
    expect(ExclusionViolation::isExclusion(queryException('23P01')))->toBeTrue();
});

it('ignores other integrity violations', function (string $sqlState) {
    expect(ExclusionViolation::isExclusion(queryException($sqlState)))->toBeFalse();
})->with(['23505', '23503', '23514']);
