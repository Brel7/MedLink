<?php

namespace App\Models;

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use Carbon\CarbonImmutable;
use Database\Factories\RendezVousFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rendez-vous d'un dossier patient avec un praticien, dans une clinique. Le motif est une donnée de
 * santé : chiffré au repos, jamais transmis à l'administratif, aux emails ni au journal d'audit.
 *
 * @property int $id
 * @property int $patient_id
 * @property int $praticien_id
 * @property int $clinique_id
 * @property CarbonImmutable $debut
 * @property CarbonImmutable $fin
 * @property string|null $motif
 * @property StatutRendezVous $statut
 * @property Role|null $annule_par
 * @property CarbonImmutable|null $annule_le
 * @property int|null $reserve_par_user_id
 * @property int|null $remplace_id
 * @property CarbonImmutable|null $rappel_envoye_le
 * @property CarbonImmutable|null $created_at
 * @property-read Patient $patient
 * @property-read Praticien $praticien
 * @property-read Clinique $clinique
 * @property-read RendezVous|null $remplace
 */
class RendezVous extends Model
{
    /** @use HasFactory<RendezVousFactory> */
    use HasFactory;

    protected $table = 'rendez_vous';

    protected $fillable = [
        'patient_id', 'praticien_id', 'clinique_id', 'debut', 'fin', 'motif', 'statut',
        'annule_par', 'annule_le', 'reserve_par_user_id', 'remplace_id', 'rappel_envoye_le',
    ];

    protected function casts(): array
    {
        return [
            'motif' => 'encrypted',
            'statut' => StatutRendezVous::class,
            'annule_par' => Role::class,
            'annule_le' => 'immutable_datetime',
            'rappel_envoye_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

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
     * Instant absolu, stocké en UTC avec son décalage (même règle que les absences).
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

    /**
     * @param  Builder<RendezVous>  $query
     */
    public function scopeConfirmes(Builder $query): void
    {
        $query->where('statut', StatutRendezVous::Confirme->value);
    }

    /**
     * @param  Builder<RendezVous>  $query
     */
    public function scopeFuturs(Builder $query): void
    {
        $query->where('debut', '>', CarbonImmutable::now()->utc());
    }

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

    /** @return BelongsTo<Clinique, $this> */
    public function clinique(): BelongsTo
    {
        return $this->belongsTo(Clinique::class);
    }

    /** @return BelongsTo<RendezVous, $this> */
    public function remplace(): BelongsTo
    {
        return $this->belongsTo(RendezVous::class, 'remplace_id');
    }
}
