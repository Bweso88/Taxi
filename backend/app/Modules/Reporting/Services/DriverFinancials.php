<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Core\Support\Money;
use App\Modules\DriverAccount\Services\DriverLedger;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Payroll\Models\DriverPayroll;
use App\Modules\Revenue\Models\DailyRevenue;
use Illuminate\Support\Collection;

/**
 * Fiche financière cumulée d'un chauffeur : recettes générées, commissions, avances, prêts,
 * remboursements, dettes, paiements et historique chronologique des opérations.
 */
class DriverFinancials
{
    public function __construct(private DriverLedger $ledger) {}

    public function for(Driver $driver): array
    {
        $revenues = DailyRevenue::active()->validated()->where('driver_id', $driver->id)
            ->selectRaw('commission_rate, SUM(amount) as revenue, SUM(remitted_amount) as remitted')
            ->groupBy('commission_rate')->toBase()->get();

        $payrolls = DriverPayroll::where('driver_id', $driver->id)->get();
        $ledger = $this->ledger->summary($driver);

        return [
            'revenue_total' => (int) $revenues->sum('revenue'),
            'remitted_total' => (int) $revenues->sum('remitted'),
            'commission_total' => (int) $revenues->sum(fn ($r) => Money::percent((int) $r->revenue, (string) $r->commission_rate)),
            ...$ledger,
            'debt_remaining' => max(0, $ledger['balance']),
            'commission_validated' => (int) $payrolls->sum('commission_amount'),
            'commission_paid' => (int) $payrolls->sum('paid_amount'),
            'remaining_to_pay' => (int) $payrolls->sum(fn ($p) => $p->remaining()),
        ];
    }

    /**
     * Historique chronologique (du plus récent au plus ancien) : opérations du compte,
     * rémunérations validées et paiements.
     */
    public function history(Driver $driver, int $limit = 100): Collection
    {
        $transactions = $driver->transactions()->with('authorizer')->latest('date')->latest('id')->limit($limit)->get()
            ->map(fn ($t) => [
                'kind' => 'transaction',
                'id' => $t->id,
                'date' => $t->date->toDateString(),
                'type' => $t->type->value,
                'label' => $t->type->label(),
                'description' => $t->reason,
                'amount' => $t->signedAmount(),
                'status' => $t->isCancelled() ? 'cancelled' : $t->status->value,
            ]);

        $payrolls = $driver->payrolls()->limit($limit)->get()->map(fn ($p) => [
            'kind' => 'payroll',
            'id' => $p->id,
            'date' => $p->period->endOfMonth()->toDateString(),
            'type' => 'payroll',
            'label' => 'Rémunération '.$p->period->locale('fr')->translatedFormat('F Y'),
            'description' => 'Commission '.Money::format($p->commission_amount).' · retenues '.Money::format($p->deductions_amount),
            'amount' => $p->net_amount,
            'status' => $p->status->value,
        ]);

        $payments = $driver->payments()->limit($limit)->get()->map(fn ($p) => [
            'kind' => 'payment',
            'id' => $p->id,
            'date' => $p->paid_on->toDateString(),
            'type' => 'payment',
            'label' => 'Paiement reçu',
            'description' => $p->method->label().' · '.$p->receipt_number,
            'amount' => $p->amount,
            'status' => $p->isCancelled() ? 'cancelled' : 'paid',
        ]);

        return $transactions->concat($payrolls)->concat($payments)
            ->sortByDesc(fn ($i) => $i['date'].sprintf('%02d', ['payment' => 3, 'payroll' => 2, 'transaction' => 1][$i['kind']]))
            ->values()->take($limit);
    }
}
