<?php

namespace App\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Point d'entrée unique du journal d'audit : qui, quoi, quand, depuis où, avec quel résultat.
 * Le contexte ne doit contenir ni donnée médicale ni secret ; les clés sensibles sont retirées.
 */
class AuditLogger
{
    /** Sous-chaînes de clés jamais journalisées. */
    private const FORBIDDEN_KEYS = ['password', 'code', 'token', 'secret', 'recovery'];

    /**
     * @param  array<string, mixed>  $context
     */
    public function record(
        string $action,
        ?Model $subject = null,
        AuditResult $result = AuditResult::Success,
        array $context = [],
    ): AuditLog {
        $request = request();
        $userAgent = $request->userAgent();

        return AuditLog::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject !== null ? (string) $subject->getKey() : null,
            'ip' => $request->ip(),
            'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 512) : null,
            'result' => $result,
            'context' => $this->sanitize($context),
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function sanitize(array $context): array
    {
        return array_filter(
            $context,
            fn (string $key) => ! $this->isForbidden($key),
            ARRAY_FILTER_USE_KEY,
        );
    }

    private function isForbidden(string $key): bool
    {
        foreach (self::FORBIDDEN_KEYS as $forbidden) {
            if (str_contains(strtolower($key), $forbidden)) {
                return true;
            }
        }

        return false;
    }
}
