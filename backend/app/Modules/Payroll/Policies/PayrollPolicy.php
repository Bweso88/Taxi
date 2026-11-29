<?php

namespace App\Modules\Payroll\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Payroll\Models\DriverPayroll;

/** Rémunérations : consultation par le personnel, validation, paiement et clôture par le propriétaire. */
class PayrollPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, DriverPayroll $payroll): bool
    {
        return $user->isStaff() || $user->driver?->id === $payroll->driver_id;
    }

    public function validate(User $user): bool
    {
        return $user->isAdmin();
    }

    public function pay(User $user): bool
    {
        return $user->isAdmin();
    }

    public function close(User $user): bool
    {
        return $user->isAdmin();
    }
}
