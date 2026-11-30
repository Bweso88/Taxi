<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Notification de rappel destinée au personnel (assurance, vidange). L'état « lu » est propre à
 * chaque utilisateur.
 */
class AppNotification extends Model
{
    protected $fillable = ['type', 'severity', 'title', 'body', 'vehicle_id', 'due_on', 'key'];

    protected function casts(): array
    {
        return ['due_on' => DateOnly::class];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function readers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'app_notification_reads')->withPivot('read_at');
    }
}
