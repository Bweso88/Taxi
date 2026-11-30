<?php

namespace App\Modules\Financing\Policies;

use App\Modules\Identity\Models\User;

/** Dettes de l'entreprise : consultation par le personnel (lecteur compris), gestion par le propriétaire. */
class BusinessDebtPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function manage(User $user): bool
    {
        return $user->isAdmin();
    }
}
