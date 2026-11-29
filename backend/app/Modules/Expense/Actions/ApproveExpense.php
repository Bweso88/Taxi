<?php

namespace App\Modules\Expense\Actions;

use App\Modules\Expense\Models\Expense;
use App\Modules\Identity\Models\User;
use Illuminate\Validation\ValidationException;

class ApproveExpense
{
    public function __invoke(Expense $expense, User $by): Expense
    {
        if ($expense->isCancelled() || $expense->approved_at) {
            throw ValidationException::withMessages(['expense' => 'Cette dépense ne peut pas être approuvée.']);
        }
        $expense->forceFill(['approved_by' => $by->id, 'approved_at' => now()])->save();

        return $expense;
    }
}
