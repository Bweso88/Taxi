<?php

namespace App\Modules\Core\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'action', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'reason', 'ip_address'];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array'];
    }

    public static function record(Model $model, string $action, ?array $old = null, ?array $new = null, ?string $reason = null): self
    {
        $hidden = ['password', 'remember_token'];

        return self::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'old_values' => $old === null ? null : array_diff_key($old, array_flip($hidden)),
            'new_values' => $new === null ? null : array_diff_key($new, array_flip($hidden)),
            'reason' => $reason,
            'ip_address' => app()->runningInConsole() ? null : Request::ip(),
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
