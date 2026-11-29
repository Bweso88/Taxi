<?php

namespace App\Modules\Core\Concerns;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Les opérations financières ne sont jamais supprimées : elles sont annulées avec un motif,
 * l'auteur et la date, et l'annulation est inscrite au journal d'audit.
 *
 * @property Carbon|null $cancelled_at
 */
trait Cancellable
{
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull($query->qualifyColumn('cancelled_at'));
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function cancel(User $by, string $reason): void
    {
        $this->forceFill([
            'cancelled_at' => now(),
            'cancelled_by' => $by->id,
            'cancel_reason' => $reason,
        ])->saveQuietly();

        AuditLog::record($this, 'cancelled', reason: $reason);
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
