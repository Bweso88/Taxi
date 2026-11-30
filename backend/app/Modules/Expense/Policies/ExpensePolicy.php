<?php

namespace App\Modules\Expense\Policies;

use App\Modules\Expense\Models\Expense;
use App\Modules\Identity\Models\User;

class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user): bool
    {
        return $user->isStaff();
    }

    public function create(User $user): bool
    {
        return $user->canOperate();
    }

    public function approve(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Le gestionnaire peut annuler sa saisie tant qu'elle n'est pas approuvée. */
    public function cancel(User $user, Expense $expense): bool
    {
        return $user->isAdmin() || ($user->isManager() && ! $expense->approved_at && $expense->recorded_by === $user->id);
    }
}
