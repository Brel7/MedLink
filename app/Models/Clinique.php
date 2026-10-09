<?php

namespace App\Models;

use Database\Factories\CliniqueFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Clinique du réseau (ADM-03). Jamais supprimée, seulement désactivée.
 *
 * @property int $id
 * @property string $nom
 * @property string $ville
 * @property string|null $adresse
 * @property string $couleur Couleur de l'agenda, au format #RRGGBB
 * @property bool $active
 */
class Clinique extends Model
{
    /** @use HasFactory<CliniqueFactory> */
    use HasFactory;

    protected $fillable = ['nom', 'ville', 'adresse', 'couleur', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /** @return BelongsToMany<Praticien, $this> */
    public function praticiens(): BelongsToMany
    {
        return $this->belongsToMany(Praticien::class);
    }

    /** @return HasMany<Fermeture, $this> */
    public function fermetures(): HasMany
    {
        return $this->hasMany(Fermeture::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }
}
