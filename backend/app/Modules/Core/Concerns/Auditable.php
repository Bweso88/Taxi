<?php

namespace App\Modules\Core\Concerns;

use App\Modules\Core\Models\AuditLog;

/**
 * Trace automatiquement la création et chaque modification du modèle (valeurs avant / après).
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn ($model) => AuditLog::record($model, 'created', new: $model->getAttributes()));

        static::updated(function ($model) {
            $changes = collect($model->getChanges())->except('updated_at');
            if ($changes->isEmpty()) {
                return;
            }
            AuditLog::record(
                $model,
                'updated',
                old: collect($model->getOriginal())->only($changes->keys())->all(),
                new: $changes->all(),
            );
        });
    }
}
