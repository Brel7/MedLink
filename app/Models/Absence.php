<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AbsenceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Absence d'un praticien, sur une clinique ou sur toutes (clinique_id NULL). Volontairement sans
 * motif : minimisation des données.
 *
 * @property int $id
 * @property int $praticien_id
 * @property int|null $clinique_id
 * @property CarbonImmutable $debut
 * @property CarbonImmutable $fin
 * @property-read Praticien $praticien
 * @property-read Clinique|null $clinique
 */
class Absence extends Model
{
    /** @use HasFactory<AbsenceFactory> */
    use HasFactory;

    protected $fillable = ['praticien_id', 'clinique_id', 'debut', 'fin'];

    protected function casts(): array
    {
        return ['debut' => 'immutable_datetime', 'fin' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Praticien, $this> */
    public function praticien(): BelongsTo
    {
        return $this->belongsTo(Praticien::class);
    }

    /** @return BelongsTo<Clinique, $this> */
    public function clinique(): BelongsTo
    {
        return $this->belongsTo(Clinique::class);
    }
}
