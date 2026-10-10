<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Maintenance annoncée au moins 48 h à l'avance (SEC-09). Les dates sont stockées en UTC.
 *
 * @property int $id
 * @property CarbonImmutable $debut
 * @property CarbonImmutable $fin
 * @property string $message
 * @property int $annoncee_par_user_id
 * @property CarbonImmutable|null $annulee_le
 * @property int|null $annulee_par_user_id
 * @property CarbonImmutable $created_at
 */
class Maintenance extends Model
{
    /** Pas de `updated_at` : une maintenance ne se modifie pas, elle s'annule. */
    public const UPDATED_AT = null;

    protected $fillable = ['debut', 'fin', 'message', 'annoncee_par_user_id'];

    protected function casts(): array
    {
        return [
            'debut' => 'immutable_datetime',
            'fin' => 'immutable_datetime',
            'annulee_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * Maintenances non annulées dont la fin est à venir (en cours comprises).
     *
     * @param  Builder<Maintenance>  $query
     * @return Builder<Maintenance>
     */
    public function scopeAnnoncees(Builder $query): Builder
    {
        return $query->whereNull('annulee_le')->where('fin', '>', now());
    }

    /**
     * Représentation envoyée à l'interface : dates ISO 8601 à l'heure de Tunis, texte brut (React l'échappe).
     *
     * @return array{debut: string, fin: string, message: string}
     */
    public function pourAffichage(): array
    {
        $fuseau = (string) config('medlink.agenda.timezone');

        return [
            'debut' => $this->debut->setTimezone($fuseau)->toIso8601String(),
            'fin' => $this->fin->setTimezone($fuseau)->toIso8601String(),
            'message' => $this->message,
        ];
    }
}
