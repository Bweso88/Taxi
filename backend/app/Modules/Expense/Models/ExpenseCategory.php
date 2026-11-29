<?php

namespace App\Modules\Expense\Models;

use App\Modules\Expense\Enums\ExpenseGroup;
use Illuminate\Database\Eloquent\Model;

/** @property ExpenseGroup $group */
class ExpenseCategory extends Model
{
    protected $fillable = ['group', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['group' => ExpenseGroup::class, 'is_active' => 'boolean'];
    }
}
