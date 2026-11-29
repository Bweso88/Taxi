<?php

namespace App\Modules\Expense\Actions;

use App\Modules\Core\Support\PeriodLock;
use App\Modules\Expense\Models\Expense;
use App\Modules\Identity\Models\User;
use Illuminate\Validation\ValidationException;

class CancelExpense
{
    public function __invoke(Expense $expense, string $reason, User $by): void
    {
        if ($expense->isCancelled()) {
            throw ValidationException::withMessages(['expense' => 'Cette dépense est déjà annulée.']);
        }
        PeriodLock::assertOpen($expense->date);
        $expense->cancel($by, $reason);
    }
}
