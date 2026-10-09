<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Code d'activation remis en clinique (RG-09) : haché, à usage unique, valable 7 jours.
 *
 * @property int $id
 * @property int $patient_id
 * @property string $code_hash
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property int $attempts
 * @property Carbon $created_at
 */
class ActivationCode extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['patient_id', 'code_hash', 'expires_at', 'used_at', 'attempts'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function isUsable(): bool
    {
        return $this->used_at === null
            && $this->expires_at->isFuture()
            && $this->attempts < config('medlink.activation.max_attempts');
    }
}
