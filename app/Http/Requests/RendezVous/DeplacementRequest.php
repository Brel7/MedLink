<?php

namespace App\Http\Requests\RendezVous;

use App\Models\Clinique;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** Nouveau créneau d'un rendez-vous déplacé par le praticien ou le standard (même praticien). */
class DeplacementRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'clinique_id' => ['required', 'integer', 'exists:cliniques,id'],
            'debut' => ['required', 'string', 'date_format:Y-m-d\TH:i:sP'],
        ];
    }

    public function clinique(): Clinique
    {
        return Clinique::query()->findOrFail((int) $this->validated('clinique_id'));
    }

    public function debut(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('debut'))
            ->setTimezone((string) config('medlink.agenda.timezone'));
    }
}
