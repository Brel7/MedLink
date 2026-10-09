<?php

namespace App\Models;

use Database\Factories\DisponibiliteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Plage de la semaine type d'un praticien dans une clinique (PRA-03). Les heures sont stockées en
 * minutes depuis minuit, heure de Tunis.
 *
 * @property int $id
 * @property int $praticien_id
 * @property int $clinique_id
 * @property int $jour_semaine 1 = lundi … 7 = dimanche (ISO)
 * @property int $debut_minutes
 * @property int $fin_minutes
 * @property-read Praticien $praticien
 * @property-read Clinique $clinique
 */
class Disponibilite extends Model
{
    /** @use HasFactory<DisponibiliteFactory> */
    use HasFactory;

    /** Jours de la semaine, numérotés à la norme ISO (1 = lundi). */
    public const JOURS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

    protected $fillable = ['praticien_id', 'clinique_id', 'jour_semaine', 'debut_minutes', 'fin_minutes'];

    protected function casts(): array
    {
        return ['jour_semaine' => 'integer', 'debut_minutes' => 'integer', 'fin_minutes' => 'integer'];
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

    public function debut(): string
    {
        return self::formatMinutes($this->debut_minutes);
    }

    public function fin(): string
    {
        return self::formatMinutes($this->fin_minutes);
    }

    public static function formatMinutes(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
