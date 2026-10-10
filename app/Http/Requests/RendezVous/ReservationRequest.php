<?php

namespace App\Http\Requests\RendezVous;

use App\Models\Patient;
use App\Models\RendezVous;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Réservation par le patient connecté (PAT-05). Le dossier vient toujours du compte, jamais de la
 * requête ; la fin du rendez-vous est recalculée par le serveur.
 */
class ReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->patient !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'praticien_id' => ['required', 'integer', 'exists:praticiens,id'],
            'clinique_id' => ['required', 'integer', 'exists:cliniques,id'],
            // Instant complet avec son décalage : « 09:00 » sans fuseau serait ambigu.
            'debut' => ['required', 'string', 'date_format:Y-m-d\TH:i:sP'],
            'motif' => ['nullable', 'string', 'max:500'],
            'remplace_id' => ['nullable', 'integer'],
        ];
    }

    public function patient(): Patient
    {
        /** @var Patient */
        return $this->user()?->patient;
    }

    public function debut(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('debut'))
            ->setTimezone((string) config('medlink.agenda.timezone'));
    }

    public function motif(): ?string
    {
        $motif = $this->validated('motif');

        return is_string($motif) ? $motif : null;
    }

    /** Rendez-vous à remplacer : uniquement un rendez-vous du dossier connecté, sinon 404. */
    public function remplace(): ?RendezVous
    {
        $id = $this->validated('remplace_id');

        return $id === null
            ? null
            : RendezVous::query()->where('patient_id', $this->patient()->id)->findOrFail((int) $id);
    }
}
