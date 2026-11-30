<?php

namespace App\Modules\Fleet\Policies;

use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;

/**
 * Véhicules et chauffeurs : consultation par le personnel, gestion par le propriétaire.
 * Un chauffeur ne voit que sa propre fiche et son véhicule actuel.
 */
class FleetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Vehicle|Driver $model): bool
    {
        if ($user->isStaff()) {
            return true;
        }
        $driver = $user->driver;

        return $model instanceof Driver
            ? $driver?->is($model) ?? false
            : $driver?->currentAssignment?->vehicle_id === $model->id;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Signaler une panne ou une remise en service : propriétaire et gestionnaire. */
    public function changeStatus(User $user): bool
    {
        return $user->canOperate();
    }

    public function assign(User $user): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Vehicle|Driver $model): bool
    {
        return $user->isAdmin();
    }
}
