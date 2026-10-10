<?php

namespace App\Statistiques;

use Carbon\CarbonImmutable;

/**
 * Période de statistiques : deux dates de Tunis, inclusives. Les bornes en instants sont minuit à Tunis
 * (la base est en UTC), jamais minuit UTC.
 */
final readonly class Periode
{
    /** Durée de la période par défaut, en jours. */
    private const DEFAUT_JOURS = 30;

    public function __construct(
        public CarbonImmutable $du,
        public CarbonImmutable $au,
    ) {}

    /**
     * @param  array<string, mixed>  $valide  Clés `du` et `au` (Y-m-d) déjà validées, toutes deux facultatives.
     */
    public static function depuis(array $valide): self
    {
        $fuseau = (string) config('medlink.agenda.timezone');
        $du = self::date($valide['du'] ?? null, $fuseau);
        $au = self::date($valide['au'] ?? null, $fuseau);

        $au ??= $du === null ? CarbonImmutable::today($fuseau) : CarbonImmutable::today($fuseau)->max($du);
        $du ??= $au->subDays(self::DEFAUT_JOURS - 1);

        return new self($du, $au);
    }

    private static function date(mixed $valeur, string $fuseau): ?CarbonImmutable
    {
        return is_string($valeur) && $valeur !== ''
            ? (CarbonImmutable::createFromFormat('!Y-m-d', $valeur, $fuseau) ?: null)
            : null;
    }

    /** Premier instant de la période (minuit à Tunis). */
    public function debut(): CarbonImmutable
    {
        return $this->du->startOfDay();
    }

    /** Premier instant après la période (borne exclusive). */
    public function finExclusive(): CarbonImmutable
    {
        return $this->au->addDay()->startOfDay();
    }

    /** Nombre de jours, bornes comprises ; nul ou négatif si la fin précède le début. */
    public function jours(): int
    {
        return (int) $this->du->diffInDays($this->au, false) + 1;
    }
}
