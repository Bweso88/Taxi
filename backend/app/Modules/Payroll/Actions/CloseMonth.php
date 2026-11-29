<?php

namespace App\Modules\Payroll\Actions;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Support\Period;
use App\Modules\Core\Support\PeriodLock;
use App\Modules\DriverAccount\Enums\TransactionStatus;
use App\Modules\DriverAccount\Models\DriverTransaction;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Identity\Models\User;
use App\Modules\Payroll\Models\DriverPayroll;
use App\Modules\Payroll\Models\MonthlyClosure;
use App\Modules\Reporting\Services\FinanceSummary;
use App\Modules\Revenue\Enums\RevenueStatus;
use App\Modules\Revenue\Models\DailyRevenue;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Clôture mensuelle : valide les rémunérations restantes, fige la synthèse financière du mois
 * et verrouille toutes les opérations datées de ce mois.
 */
class CloseMonth
{
    public function __construct(private ValidatePayroll $validatePayroll, private FinanceSummary $summary) {}

    public function __invoke(Period $period, User $by): MonthlyClosure
    {
        if (! $period->hasEnded()) {
            throw ValidationException::withMessages(['period' => "Le mois de {$period->label()} n'est pas terminé : clôture impossible."]);
        }
        if (PeriodLock::isClosed($period)) {
            throw ValidationException::withMessages(['period' => "Le mois de {$period->label()} est déjà clôturé."]);
        }
        $previous = $period->previous();
        $previousHasActivity = DailyRevenue::active()->between($previous->startDate(), $previous->endDate())->exists();
        if ($previousHasActivity && ! PeriodLock::isClosed($previous)) {
            throw ValidationException::withMessages(['period' => "Clôturez d'abord le mois de {$previous->label()}."]);
        }

        $range = [$period->startDate(), $period->endDate()];
        $declared = DailyRevenue::active()->whereBetween('date', $range)->where('status', RevenueStatus::Declared)->count();
        if ($declared > 0) {
            throw ValidationException::withMessages(['period' => "{$declared} recette(s) déclarée(s) restent à valider ou annuler avant la clôture."]);
        }
        $requests = DriverTransaction::active()->whereBetween('date', $range)->where('status', TransactionStatus::Requested)->count();
        if ($requests > 0) {
            throw ValidationException::withMessages(['period' => "{$requests} demande(s) d'avance ou de prêt restent à traiter avant la clôture."]);
        }

        return DB::transaction(function () use ($period, $by, $range) {
            $driverIds = DailyRevenue::active()->validated()->whereBetween('date', $range)->distinct()->pluck('driver_id');
            $alreadyValidated = DriverPayroll::where('period', $period->startDate())->pluck('driver_id');

            foreach (Driver::withTrashed()->whereIn('id', $driverIds->diff($alreadyValidated))->get() as $driver) {
                ($this->validatePayroll)($driver, $period, $by);
            }

            $closure = MonthlyClosure::create([
                'period' => $period->startDate(),
                'summary' => $this->summary->totals($period->startDate(), $period->endDate()),
                'closed_by' => $by->id,
                'closed_at' => now(),
            ]);
            AuditLog::record($closure, 'closed', new: $closure->summary);

            return $closure;
        });
    }
}
