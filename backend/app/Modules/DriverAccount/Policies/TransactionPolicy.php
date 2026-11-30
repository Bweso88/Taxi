<?php

namespace App\Modules\DriverAccount\Policies;

use App\Modules\DriverAccount\Models\DriverTransaction;
use App\Modules\Identity\Models\User;

class TransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function create(User $user): bool
    {
        return $user->canOperate();
    }

    /** Validation des avances et prêts : propriétaire uniquement. */
    public function review(User $user): bool
    {
        return $user->isAdmin();
    }

    public function cancel(User $user, DriverTransaction $transaction): bool
    {
        return $user->isAdmin();
    }
}
