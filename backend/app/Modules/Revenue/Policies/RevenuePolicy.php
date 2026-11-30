<?php

namespace App\Modules\Revenue\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Revenue\Enums\RevenueStatus;
use App\Modules\Revenue\Models\DailyRevenue;

class RevenuePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, DailyRevenue $revenue): bool
    {
        return $user->isStaff() || $user->driver?->id === $revenue->driver_id;
    }

    public function create(User $user): bool
    {
        return $user->canOperate();
    }

    /** Déclaration par le chauffeur lui-même. */
    public function declare(User $user): bool
    {
        return $user->isDriver() && $user->driver !== null;
    }

    /** Une recette validée ne peut être corrigée que par le propriétaire. */
    public function update(User $user, DailyRevenue $revenue): bool
    {
        return $user->isAdmin() || ($user->isManager() && $revenue->status === RevenueStatus::Declared);
    }

    public function validate(User $user): bool
    {
        return $user->canOperate();
    }

    public function remit(User $user): bool
    {
        return $user->canOperate();
    }

    public function cancel(User $user, DailyRevenue $revenue): bool
    {
        return $this->update($user, $revenue);
    }
}
