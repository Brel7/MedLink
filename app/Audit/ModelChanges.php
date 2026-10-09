<?php

namespace App\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Champs modifiés d'un modèle, au format du journal d'audit : [champ => [avant, après]].
 * À appeler après fill() et avant save().
 */
final class ModelChanges
{
    /** @return array<string, array{0: mixed, 1: mixed}> */
    public static function of(Model $model): array
    {
        $changes = [];

        foreach (array_keys($model->getDirty()) as $field) {
            if (in_array($field, ['created_at', 'updated_at'], true)) {
                continue;
            }

            $changes[$field] = [$model->getOriginal($field), $model->getAttribute($field)];
        }

        return $changes;
    }
}
