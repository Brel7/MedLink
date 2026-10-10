<?php

namespace App\Models;

use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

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
 */
class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory;

    protected $fillable = [
        'record_number', 'first_name', 'last_name', 'birth_date', 'phone', 'user_id', 'consent_at', 'consent_version',
    ];

    protected function casts(): array
    {
        return [
            'first_name' => 'encrypted',
            'last_name' => 'encrypted',
            'birth_date' => 'encrypted',
            'phone' => 'encrypted',
            'consent_at' => 'datetime',
        ];
    }

    public static function normalizeRecordNumber(string $recordNumber): string
    {
        return strtoupper(trim($recordNumber));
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
