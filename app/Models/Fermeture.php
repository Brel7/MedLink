<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\FermetureFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fermeture d'une clinique pour une journée (jour férié, fermeture exceptionnelle).
 *
 * @property int $id
 * @property int $clinique_id
 * @property CarbonImmutable $date
 * @property string $libelle
 * @property-read Clinique $clinique
 */
class Fermeture extends Model
{
    /** @use HasFactory<FermetureFactory> */
    use HasFactory;

    protected $fillable = ['clinique_id', 'date', 'libelle'];

    protected function casts(): array
    {
        return ['date' => 'immutable_date'];
    }

    /** @return BelongsTo<Clinique, $this> */
    public function clinique(): BelongsTo
    {
        return $this->belongsTo(Clinique::class);
    }
}
