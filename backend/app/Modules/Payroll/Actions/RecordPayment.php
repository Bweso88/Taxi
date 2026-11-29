<?php

namespace App\Modules\Payroll\Actions;

use App\Modules\Core\Support\PeriodLock;
use App\Modules\Fleet\Enums\PaymentMethod;
use App\Modules\Identity\Models\User;
use App\Modules\Payroll\Enums\PayrollStatus;
use App\Modules\Payroll\Models\DriverPayment;
use App\Modules\Payroll\Models\DriverPayroll;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Paiement total ou partiel d'une rémunération validée. Le cumul des paiements ne peut
 * jamais dépasser le net à payer : une commission ne peut pas être payée deux fois.
 */
class RecordPayment
{
    public function __invoke(DriverPayroll $payroll, int $amount, PaymentMethod $method, string $paidOn, ?string $reference, User $by): DriverPayment
    {
        PeriodLock::assertOpen($paidOn, field: 'paid_on');

        return DB::transaction(function () use ($payroll, $amount, $method, $paidOn, $reference, $by) {
            $payroll = DriverPayroll::whereKey($payroll->id)->lockForUpdate()->firstOrFail();

            if ($amount > $payroll->remaining()) {
                throw ValidationException::withMessages([
                    'amount' => 'Le montant dépasse le reste à payer ('.number_format($payroll->remaining(), 0, ',', ' ').' FCFA).',
                ]);
            }

            $payment = DriverPayment::create([
                'driver_payroll_id' => $payroll->id,
                'driver_id' => $payroll->driver_id,
                'paid_on' => $paidOn,
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
                'receipt_number' => 'TMP-'.uniqid(),
                'recorded_by' => $by->id,
            ]);
            $payment->forceFill(['receipt_number' => sprintf('REC-%s-%06d', substr($paidOn, 0, 4), $payment->id)])->saveQuietly();

            $payroll->paid_amount += $amount;
            $payroll->status = $payroll->remaining() === 0 ? PayrollStatus::Paid : PayrollStatus::PartiallyPaid;
            $payroll->save();

            return $payment;
        });
    }
}
