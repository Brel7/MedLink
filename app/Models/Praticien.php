<?php

namespace App\Models;

use Database\Factories\PraticienFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fiche métier d'un compte de rôle praticien : spécialité et cliniques d'exercice (ADM-03).
 * Le nom affiché reste celui du compte.
 *
 * @property int $id
 * @property int $user_id
 * @property int $specialite_id
 * @property-read User $user
 * @property-read Specialite $specialite
 */
class Praticien extends Model
{
    /** @use HasFactory<PraticienFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'specialite_id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Specialite, $this> */
    public function specialite(): BelongsTo
    {
        return $this->belongsTo(Specialite::class);
    }

    /** @return BelongsToMany<Clinique, $this> */
    public function cliniques(): BelongsToMany
    {
        return $this->belongsToMany(Clinique::class);
    }

    /** @return HasMany<Disponibilite, $this> */
    public function disponibilites(): HasMany
    {
        return $this->hasMany(Disponibilite::class);
    }

    /** @return HasMany<Absence, $this> */
    public function absences(): HasMany
    {
        return $this->hasMany(Absence::class);
    }

    /** @return HasMany<RendezVous, $this> */
    public function rendezVous(): HasMany
    {
        return $this->hasMany(RendezVous::class);
    }

    /** @return HasMany<CompteRendu, $this> */
    public function comptesRendus(): HasMany
    {
        return $this->hasMany(CompteRendu::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }
}
