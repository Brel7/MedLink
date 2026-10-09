<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\AbsenceFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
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

    /** @return Attribute<CarbonImmutable|null, DateTimeInterface|string|null> */
    protected function debut(): Attribute
    {
        return self::instant();
    }

    /** @return Attribute<CarbonImmutable|null, DateTimeInterface|string|null> */
    protected function fin(): Attribute
    {
        return self::instant();
    }

    /**
     * Instant absolu : une heure saisie à Tunis est convertie en UTC avant l'écriture. Sans cela,
     * Laravel enregistrerait « 08:40 » sans décalage et PostgreSQL le lirait comme 08:40 UTC.
     *
     * @return Attribute<CarbonImmutable|null, DateTimeInterface|string|null>
     */
    private static function instant(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === null ? null : CarbonImmutable::parse($value, 'UTC'),
            set: fn (DateTimeInterface|string|null $value) => $value === null
                ? null
                : CarbonImmutable::parse($value)->utc()->format('Y-m-d H:i:sP'),
        );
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
