<?php

namespace App\Agenda;

use Carbon\CarbonImmutable;

/** Créneau calculé (non stocké) : [start, end) dans une clinique, pour un praticien. */
final readonly class Slot
{
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public int $praticienId,
        public int $cliniqueId,
    ) {}
}
