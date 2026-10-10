<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Alerte de sécurité levée par l'analyse du journal (DSI-03). Les détails ne contiennent que des chiffres :
 * jamais de donnée médicale, de nom de patient ni de numéro de dossier.
 *
 * @property int $id
 * @property string $regle_code
 * @property int|null $user_id
 * @property string|null $ip
 * @property string $cible
 * @property Carbon $fenetre_debut
 * @property array<string, mixed> $details
 * @property Carbon $detectee_le
 * @property Carbon|null $traitee_le
 * @property int|null $traitee_par_user_id
 * @property string|null $note
 */
class Alerte extends Model
{
    public $timestamps = false;

    protected $table = 'alertes';

    protected $fillable = ['regle_code', 'user_id', 'ip', 'cible', 'fenetre_debut', 'details', 'detectee_le', 'traitee_le', 'traitee_par_user_id', 'note'];

    protected function casts(): array
    {
        return [
            'fenetre_debut' => 'datetime',
            'details' => 'array',
            'detectee_le' => 'datetime',
            'traitee_le' => 'datetime',
        ];
    }

    public function estTraitee(): bool
    {
        return $this->traitee_le !== null;
    }

    /**
     * @param  Builder<Alerte>  $query
     * @return Builder<Alerte>
     */
    public function scopeATraiter(Builder $query): Builder
    {
        return $query->whereNull('traitee_le');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function traiteePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traitee_par_user_id');
    }
}
