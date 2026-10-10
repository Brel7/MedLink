<?php

namespace App\Models;

use Database\Factories\CompteRenduFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Compte-rendu de consultation (PRA-05) : le contenu vit dans ses versions, jamais modifiées (RG-10).
 *
 * @property int $id
 * @property int $patient_id
 * @property int $praticien_id
 * @property int|null $rendez_vous_id
 * @property-read Patient $patient
 * @property-read Praticien $praticien
 * @property-read CompteRenduVersion $derniereVersion
 */
class CompteRendu extends Model
{
    /** @use HasFactory<CompteRenduFactory> */
    use HasFactory;

    protected $table = 'comptes_rendus';

    protected $fillable = ['patient_id', 'praticien_id', 'rendez_vous_id'];

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Praticien, $this> */
    public function praticien(): BelongsTo
    {
        return $this->belongsTo(Praticien::class);
    }

    /** @return BelongsTo<RendezVous, $this> */
    public function rendezVous(): BelongsTo
    {
        return $this->belongsTo(RendezVous::class);
    }

    /** @return HasMany<CompteRenduVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(CompteRenduVersion::class)->orderBy('numero');
    }

    /** @return HasOne<CompteRenduVersion, $this> */
    public function derniereVersion(): HasOne
    {
        return $this->hasOne(CompteRenduVersion::class)->latestOfMany('numero');
    }
}
