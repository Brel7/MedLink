<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Version d'un compte-rendu : contenu chiffré (SEC-02), en insertion seule (déclencheur PostgreSQL).
 *
 * @property int $id
 * @property int $compte_rendu_id
 * @property int $numero
 * @property string $contenu
 * @property CarbonImmutable $created_at
 */
class CompteRenduVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['compte_rendu_id', 'numero', 'contenu'];

    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'contenu' => 'encrypted',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<CompteRendu, $this> */
    public function compteRendu(): BelongsTo
    {
        return $this->belongsTo(CompteRendu::class);
    }
}
