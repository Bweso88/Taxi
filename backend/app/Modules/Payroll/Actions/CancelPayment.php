<?php

namespace App\Modules\Payroll\Actions;

use App\Modules\Core\Support\PeriodLock;
use App\Modules\Identity\Models\User;
use App\Modules\Payroll\Enums\PayrollStatus;
use App\Modules\Payroll\Models\DriverPayment;
use App\Modules\Payroll\Models\DriverPayroll;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Annulation tracée d'un paiement saisi par erreur : le reste à payer est rétabli. */
class CancelPayment
{
    public function __invoke(DriverPayment $payment, string $reason, User $by): void
    {
        if ($payment->isCancelled()) {
            throw ValidationException::withMessages(['payment' => 'Ce paiement est déjà annulé.']);
        }
        PeriodLock::assertOpen($payment->paid_on, field: 'paid_on');

        DB::transaction(function () use ($payment, $reason, $by) {
            $payroll = DriverPayroll::whereKey($payment->driver_payroll_id)->lockForUpdate()->firstOrFail();
            $payment->cancel($by, $reason);
            $payroll->paid_amount -= $payment->amount;
            $payroll->status = $payroll->paid_amount === 0 ? PayrollStatus::Validated : PayrollStatus::PartiallyPaid;
            $payroll->save();
        });
    }
}
