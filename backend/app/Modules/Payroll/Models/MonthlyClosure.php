<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Clôture d'un mois : verrouille toutes les opérations financières datées de ce mois. */
class MonthlyClosure extends Model
{
    protected $fillable = ['period', 'summary', 'closed_by', 'closed_at'];

    protected function casts(): array
    {
        return ['period' => DateOnly::class, 'summary' => 'array', 'closed_at' => 'datetime'];
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
