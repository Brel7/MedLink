<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Dossier numérique minimal d'un patient (CDC §2.3). L'identité est chiffrée au repos (SEC-02).
 *
 * @property int $id
 * @property string $record_number
 * @property string $first_name
 * @property string $last_name
 * @property string $birth_date Date au format Y-m-d (chiffrée en base)
 * @property string|null $phone
 * @property int|null $user_id
 * @property Carbon|null $consent_at
 * @property string|null $consent_version
 * @property CarbonImmutable|null $identite_controlee_le
 * @property int|null $identite_controlee_par_user_id
 */
class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory;

    protected $fillable = [
        'record_number', 'first_name', 'last_name', 'birth_date', 'phone', 'user_id', 'consent_at', 'consent_version',
        'identite_controlee_le', 'identite_controlee_par_user_id',
    ];

    protected function casts(): array
    {
        return [
            'first_name' => 'encrypted',
            'last_name' => 'encrypted',
            'birth_date' => 'encrypted',
            'phone' => 'encrypted',
            'consent_at' => 'datetime',
            'identite_controlee_le' => 'immutable_datetime',
        ];
    }

    public static function normalizeRecordNumber(string $recordNumber): string
    {
        return strtoupper(trim($recordNumber));
    }

    /**
     * Numéro du prochain dossier (ADM-04). La séquence est recalée au-dessus du plus grand numéro existant,
     * pour ne jamais percuter les numéros posés par les jeux de démonstration ; l'unicité en base reste le dernier rempart.
     */
    public static function prochainNumero(): string
    {
        $numero = (int) DB::scalar("select nextval('patients_record_seq')");
        $plusGrand = (int) DB::scalar("select coalesce(max(substring(record_number from 4)::int), 0) from patients where record_number ~ '^ML-[0-9]{6}$'");

        if ($numero <= $plusGrand) {
            $numero = (int) DB::scalar("select setval('patients_record_seq', ?)", [$plusGrand + 1]);
        }

        return sprintf('ML-%06d', $numero);
    }

    /** @return BelongsTo<User, $this> */
    public function identiteControleePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'identite_controlee_par_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ActivationCode, $this>
     */
    public function activationCodes(): HasMany
    {
        return $this->hasMany(ActivationCode::class);
    }

    public function isActivated(): bool
    {
        return $this->user_id !== null;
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
