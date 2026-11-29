<?php

namespace App\Modules\Payroll\Actions;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Support\Period;
use App\Modules\Core\Support\PeriodLock;
use App\Modules\DriverAccount\Enums\TransactionStatus;
use App\Modules\DriverAccount\Enums\TransactionType;
use App\Modules\DriverAccount\Models\DriverTransaction;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Identity\Models\User;
use App\Modules\Payroll\Enums\PayrollStatus;
use App\Modules\Payroll\Models\DriverPayroll;
use App\Modules\Payroll\Services\PayrollCalculator;
use App\Modules\Revenue\Enums\RevenueStatus;
use App\Modules\Revenue\Models\DailyRevenue;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Arrête la rémunération d'un chauffeur pour un mois, dans une transaction SQL :
 *  1. les restes non remis du mois deviennent une dette (« Recette non remise ») ;
 *  2. la commission est calculée ;
 *  3. la retenue est inscrite au compte du chauffeur (crédit), ce qui diminue sa dette
 *     une seule fois : elle ne pourra pas être déduite à nouveau le mois suivant.
 */
class ValidatePayroll
{
    public function __construct(private PayrollCalculator $calculator) {}

    public function __invoke(Driver $driver, Period $period, User $by): DriverPayroll
    {
        if ($period->isFuture()) {
            throw ValidationException::withMessages(['period' => 'Impossible de valider la paie d\'un mois futur.']);
        }
        PeriodLock::assertOpen($period->startDate(), field: 'period');

        return DB::transaction(function () use ($driver, $period, $by) {
            // Verrou sur le chauffeur : deux validations simultanées ne peuvent pas aboutir.
            Driver::whereKey($driver->id)->lockForUpdate()->first();

            if (DriverPayroll::where('driver_id', $driver->id)->where('period', $period->startDate())->exists()) {
                throw ValidationException::withMessages(['period' => "La rémunération de {$period->label()} est déjà validée pour ce chauffeur."]);
            }

            $pending = DailyRevenue::active()->where('driver_id', $driver->id)
                ->between($period->startDate(), $period->endDate())
                ->where('status', RevenueStatus::Declared)->count();
            if ($pending > 0) {
                throw ValidationException::withMessages(['period' => "{$pending} recette(s) déclarée(s) par ce chauffeur restent à valider ou annuler."]);
            }

            $this->transferShortfalls($driver, $period, $by);

            $breakdown = $this->calculator->compute($driver, $period);

            $payroll = DriverPayroll::create([
                'driver_id' => $driver->id,
                'period' => $period->startDate(),
                'gross_revenue' => $breakdown->grossRevenue,
                'commission_amount' => $breakdown->commission,
                'deductions_amount' => $breakdown->deductions,
                'net_amount' => $breakdown->net,
                'paid_amount' => 0,
                'carried_debt' => $breakdown->carriedDebt,
                'status' => $breakdown->net === 0 ? PayrollStatus::Paid : PayrollStatus::Validated,
                'details' => $breakdown->toArray(),
                'validated_by' => $by->id,
                'validated_at' => now(),
            ]);

            if ($breakdown->deductions > 0) {
                $deduction = new DriverTransaction([
                    'driver_id' => $driver->id,
                    'date' => $period->endDate(),
                    'type' => TransactionType::PayrollDeduction,
                    'amount' => $breakdown->deductions,
                    'reason' => "Retenue sur la commission de {$period->label()}",
                    'status' => TransactionStatus::Approved,
                    'driver_payroll_id' => $payroll->id,
                    'recorded_by' => $by->id,
                ]);
                $deduction->forceFill(['authorized_by' => $by->id, 'authorized_at' => now()])->save();
            }

            AuditLog::record($payroll, 'validated', new: $breakdown->toArray());

            return $payroll;
        });
    }

    private function transferShortfalls(Driver $driver, Period $period, User $by): void
    {
        $revenues = DailyRevenue::active()->validated()
            ->where('driver_id', $driver->id)
            ->between($period->startDate(), $period->endDate())
            ->whereNull('shortfall_transferred_at')
            ->whereColumn('remitted_amount', '<', 'amount')
            ->lockForUpdate()
            ->get();

        foreach ($revenues as $revenue) {
            $shortfall = new DriverTransaction([
                'driver_id' => $driver->id,
                'date' => $revenue->date,
                'type' => TransactionType::Shortfall,
                'amount' => $revenue->outstanding(),
                'reason' => 'Recette du '.$revenue->date->format('d/m/Y').' non remise',
                'status' => TransactionStatus::Approved,
                'daily_revenue_id' => $revenue->id,
                'recorded_by' => $by->id,
            ]);
            $shortfall->forceFill(['authorized_by' => $by->id, 'authorized_at' => now()])->save();
            $revenue->forceFill(['shortfall_transferred_at' => now()])->save();
        }
    }
}
