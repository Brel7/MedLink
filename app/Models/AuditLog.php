<?php

namespace App\Models;

use App\Audit\AuditResult;
use Database\Factories\AuditLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Entrée du journal d'audit, en insertion seule (SEC-06).
 * La base refuse aussi UPDATE/DELETE (trigger PostgreSQL).
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string|null $ip
 * @property string|null $user_agent
 * @property AuditResult $result
 * @property array<string, mixed> $context
 * @property Carbon $created_at
 */
class AuditLog extends Model
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'action', 'subject_type', 'subject_id', 'ip', 'user_agent', 'result', 'context',
    ];

    protected function casts(): array
    {
        return [
            'result' => AuditResult::class,
            'context' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new LogicException('Le journal d\'audit est en insertion seule.');
        }

        return parent::save($options);
    }

    public function delete(): ?bool
    {
        throw new LogicException('Le journal d\'audit est en insertion seule.');
    }
}
