<?php

namespace App\Modules\Identity\Policies;

use App\Modules\Identity\Models\User;

class UserPolicy
{
    public function manageUsers(User $user): bool
    {
        return $user->isAdmin();
    }
}
