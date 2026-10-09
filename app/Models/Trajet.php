<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Temps de trajet entre deux cliniques, fixé par l'administratif. La paire est rangée
 * (clinique_a_id < clinique_b_id) : une seule ligne par couple.
 *
 * @property int $id
 * @property int $clinique_a_id
 * @property int $clinique_b_id
 * @property int $duree_minutes
 * @property-read Clinique $cliniqueA
 * @property-read Clinique $cliniqueB
 */
class Trajet extends Model
{
    /** Plancher garanti par la contrainte PostgreSQL disponibilites_trajet_minimum. */
    public const MINIMUM_MINUTES = 60;

    protected $fillable = ['clinique_a_id', 'clinique_b_id', 'duree_minutes'];

    protected function casts(): array
    {
        return ['duree_minutes' => 'integer'];
    }

    /** @return BelongsTo<Clinique, $this> */
    public function cliniqueA(): BelongsTo
    {
        return $this->belongsTo(Clinique::class, 'clinique_a_id');
    }

    /** @return BelongsTo<Clinique, $this> */
    public function cliniqueB(): BelongsTo
    {
        return $this->belongsTo(Clinique::class, 'clinique_b_id');
    }

    /** Minutes à prévoir entre deux cliniques ; 0 dans la même clinique, le plancher si la paire n'est pas renseignée. */
    public static function minutesEntre(int $cliniqueA, int $cliniqueB): int
    {
        if ($cliniqueA === $cliniqueB) {
            return 0;
        }

        $duree = self::query()
            ->where('clinique_a_id', min($cliniqueA, $cliniqueB))
            ->where('clinique_b_id', max($cliniqueA, $cliniqueB))
            ->value('duree_minutes');

        return max((int) ($duree ?? 0), self::MINIMUM_MINUTES);
    }

    /** « 3 h 30 », « 3 h », « 45 min » */
    public static function libelle(int $minutes): string
    {
        $heures = intdiv($minutes, 60);
        $reste = $minutes % 60;

        return match (true) {
            $heures === 0 => "{$reste} min",
            $reste === 0 => "{$heures} h",
            default => sprintf('%d h %02d', $heures, $reste),
        };
    }
}
