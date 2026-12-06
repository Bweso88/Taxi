<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Core\Support\Period;
use App\Modules\DriverAccount\Enums\TransactionType;
use App\Modules\DriverAccount\Models\DriverTransaction;
use App\Modules\DriverAccount\Services\DriverLedger;
use App\Modules\Expense\Models\Expense;
use App\Modules\Financing\Models\BusinessDebt;
use App\Modules\Financing\Models\DebtPayment;
use App\Modules\Financing\Services\DebtSchedule;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Maintenance\Services\MaintenanceSummary;
use App\Modules\Payroll\Models\DriverPayment;
use App\Modules\Payroll\Models\DriverPayroll;
use App\Modules\Payroll\Services\PayrollCalculator;
use App\Modules\Revenue\Models\DailyRevenue;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use InvalidArgumentException;

/**
 * Les 12 rapports du cahier des charges. Tous les chiffres viennent des services de calcul
 * (FinanceSummary, DriverLedger, PayrollCalculator) : aucun calcul n'est dupliqué ici.
 */
class ReportBuilder
{
    public const TYPES = [
        'daily_revenues' => 'Remises de recettes (enveloppes)',
        'monthly_revenues' => 'Rapport mensuel des recettes',
        'annual' => 'Rapport annuel',
        'expenses' => 'Rapport des dépenses',
        'repairs' => 'Réparations et pièces',
        'vehicle_profitability' => 'Rentabilité par véhicule',
        'global_profitability' => 'Rentabilité globale',
        'commissions' => 'Rapport des commissions',
        'advances' => 'Rapport des avances et prêts',
        'debts' => 'Rapport des dettes',
        'repayments' => 'Rapport des remboursements',
        'driver_payments' => 'Paiements aux chauffeurs',
        'business_debts' => 'Dettes de l\'entreprise',
        'cash' => 'Rapport de caisse',
    ];

    public function __construct(
        private FinanceSummary $summary,
        private VehicleFinancials $vehicleFinancials,
        private DriverLedger $ledger,
        private PayrollCalculator $payroll,
        private MaintenanceSummary $maintenance,
    ) {}

    public function build(string $type, string $from, string $to, array $filters = []): ReportTable
    {
        if (! array_key_exists($type, self::TYPES)) {
            throw new InvalidArgumentException("Rapport inconnu : {$type}");
        }
        $subtitle = 'Du '.CarbonImmutable::parse($from)->format('d/m/Y').' au '.CarbonImmutable::parse($to)->format('d/m/Y');
        if ($type === 'annual') {
            $subtitle = 'Année '.substr($from, 0, 4);
        }

        [$columns, $rows, $totals] = $this->{lcfirst(str_replace('_', '', ucwords($type, '_')))}($from, $to, $filters);

        return new ReportTable(self::TYPES[$type], $subtitle, $columns, $rows, $totals);
    }

    private function dailyRevenues(string $from, string $to, array $filters): array
    {
        $rows = DailyRevenue::with('vehicle', 'driver')->active()->validated()->between($from, $to)
            ->when($filters['vehicle_id'] ?? null, fn ($q, $id) => $q->where('vehicle_id', $id))
            ->when($filters['driver_id'] ?? null, fn ($q, $id) => $q->where('driver_id', $id))
            ->orderBy('date')->orderBy('vehicle_id')->get()
            ->map(fn (DailyRevenue $r) => [
                'date' => $r->date->toDateString(),
                'period' => $r->isPeriod() ? 'Du '.$r->startDate()->format('d/m').' au '.$r->date->format('d/m') : 'Journée',
                'envelopes' => $r->envelopes,
                'vehicle' => $r->vehicle?->plate_number,
                'driver' => $r->driver?->fullName(),
                'amount' => $r->amount,
                'remitted' => $r->remitted_amount,
                'outstanding' => $r->outstanding(),
                'driver_share' => $r->commission(),
                'distance' => $r->distance(),
            ])->all();

        return [[
            'date' => ['label' => 'Remise', 'type' => 'date'],
            'period' => ['label' => 'Période', 'type' => 'text'],
            'envelopes' => ['label' => 'Env.', 'type' => 'number'],
            'vehicle' => ['label' => 'Véhicule', 'type' => 'text'],
            'driver' => ['label' => 'Chauffeur', 'type' => 'text'],
            'amount' => ['label' => 'Recette', 'type' => 'money'],
            'remitted' => ['label' => 'Remis', 'type' => 'money'],
            'outstanding' => ['label' => 'Reste', 'type' => 'money'],
            'driver_share' => ['label' => 'Part chauffeur', 'type' => 'money'],
            'distance' => ['label' => 'Km', 'type' => 'number'],
        ], $rows, $this->sumColumns($rows, ['envelopes', 'amount', 'remitted', 'outstanding', 'driver_share', 'distance'])];
    }

    private function monthlyRevenues(string $from, string $to, array $filters): array
    {
        $daily = $this->summary->dailyRevenue($from, $to, $filters);
        $rows = collect(CarbonPeriod::create($from, $to))->map(fn ($d) => [
            'date' => $d->toDateString(),
            'amount' => (int) ($daily[$d->toDateString()] ?? 0),
        ])->filter(fn ($r) => $r['amount'] > 0)->values()->all();
        $totals = $this->summary->totals($from, $to, $filters);

        return [[
            'date' => ['label' => 'Jour', 'type' => 'date'],
            'amount' => ['label' => 'Recettes', 'type' => 'money'],
        ], $rows, ['date' => 'Total', 'amount' => $totals['revenue']]];
    }

    private function annual(string $from, string $to, array $filters): array
    {
        $year = (int) substr($from, 0, 4);
        $rows = collect(range(1, 12))->map(function ($m) use ($year, $filters) {
            $p = Period::fromString(sprintf('%d-%02d', $year, $m));
            $t = $this->summary->totals($p->startDate(), $p->endDate(), $filters);

            return [
                'month' => ucfirst($p->label()),
                'revenue' => $t['revenue'],
                'commission' => $t['commission'],
                'owner_share' => $t['owner_share'],
                'expenses' => $t['expenses'],
                'result' => $t['owner_result'],
            ];
        })->all();

        return [[
            'month' => ['label' => 'Mois', 'type' => 'text'],
            'revenue' => ['label' => 'Recettes', 'type' => 'money'],
            'commission' => ['label' => 'Commissions', 'type' => 'money'],
            'owner_share' => ['label' => 'Part propriétaire', 'type' => 'money'],
            'expenses' => ['label' => 'Dépenses', 'type' => 'money'],
            'result' => ['label' => 'Résultat', 'type' => 'money'],
        ], $rows, ['month' => 'Total'] + $this->sumColumns($rows, ['revenue', 'commission', 'owner_share', 'expenses', 'result'])];
    }

    private function expenses(string $from, string $to, array $filters): array
    {
        $rows = Expense::with('vehicle', 'category')->active()->between($from, $to)
            ->when($filters['vehicle_id'] ?? null, fn ($q, $id) => $q->where('vehicle_id', $id))
            ->orderBy('date')->get()
            ->map(fn (Expense $e) => [
                'date' => $e->date->toDateString(),
                'vehicle' => $e->vehicle?->plate_number ?? 'Général',
                'group' => $e->category?->group->label(),
                'label' => $e->label,
                'supplier' => $e->supplier,
                'amount' => $e->amount,
            ])->all();

        return [[
            'date' => ['label' => 'Date', 'type' => 'date'],
            'vehicle' => ['label' => 'Véhicule', 'type' => 'text'],
            'group' => ['label' => 'Catégorie', 'type' => 'text'],
            'label' => ['label' => 'Désignation', 'type' => 'text'],
            'supplier' => ['label' => 'Fournisseur', 'type' => 'text'],
            'amount' => ['label' => 'Montant', 'type' => 'money'],
        ], $rows, ['date' => 'Total'] + $this->sumColumns($rows, ['amount'])];
    }

    private function repairs(string $from, string $to, array $filters): array
    {
        $rows = $this->maintenance->rows($from, $to, $filters['vehicle_id'] ?? null)->map(fn ($r) => [
            'date' => $r['date'],
            'vehicle' => $r['vehicle'],
            'system' => $r['system_label'],
            'intervention' => $r['type_label'].' — '.$r['description'],
            'part' => $r['part'],
            'quantity' => $r['part'] ? $r['quantity'] : null,
            'garage' => $r['garage'],
            'cost' => $r['cost'],
        ])->all();

        return [[
            'date' => ['label' => 'Date', 'type' => 'date'],
            'vehicle' => ['label' => 'Véhicule', 'type' => 'text'],
            'system' => ['label' => 'Système', 'type' => 'text'],
            'intervention' => ['label' => 'Intervention', 'type' => 'text'],
            'part' => ['label' => 'Pièce', 'type' => 'text'],
            'quantity' => ['label' => 'Qté', 'type' => 'number'],
            'garage' => ['label' => 'Garage', 'type' => 'text'],
            'cost' => ['label' => 'Coût', 'type' => 'money'],
        ], $rows, ['date' => 'Total'] + $this->sumColumns($rows, ['cost'])];
    }

    private function vehicleProfitability(string $from, string $to, array $filters): array
    {
        $rows = Vehicle::withTrashed()->orderBy('plate_number')
            ->when($filters['vehicle_id'] ?? null, fn ($q, $id) => $q->whereKey($id))->get()
            ->map(function (Vehicle $v) use ($from, $to) {
                $f = $this->vehicleFinancials->for($v, $from, $to);

                return [
                    'vehicle' => $v->plate_number,
                    'revenue' => $f['revenue'],
                    'commission' => $f['commission'],
                    'owner_share' => $f['owner_share'],
                    'expenses' => $f['expenses'],
                    'result' => $f['owner_result'],
                    'margin' => $f['margin'],
                    'worked_days' => $f['worked_days'],
                    'downtime_days' => $f['downtime_days'],
                ];
            })
            ->filter(fn ($r) => $r['revenue'] || $r['expenses'])->values()->all();

        return [[
            'vehicle' => ['label' => 'Véhicule', 'type' => 'text'],
            'revenue' => ['label' => 'Recettes', 'type' => 'money'],
            'commission' => ['label' => 'Commission', 'type' => 'money'],
            'owner_share' => ['label' => 'Part prop.', 'type' => 'money'],
            'expenses' => ['label' => 'Dépenses', 'type' => 'money'],
            'result' => ['label' => 'Résultat', 'type' => 'money'],
            'margin' => ['label' => 'Marge', 'type' => 'percent'],
            'worked_days' => ['label' => 'Jours trav.', 'type' => 'number'],
            'downtime_days' => ['label' => 'Jours immob.', 'type' => 'number'],
        ], $rows, ['vehicle' => 'Total'] + $this->sumColumns($rows, ['revenue', 'commission', 'owner_share', 'expenses', 'result', 'worked_days', 'downtime_days'])];
    }

    private function globalProfitability(string $from, string $to, array $filters): array
    {
        $t = $this->summary->totals($from, $to, $filters);
        $advances = app(DashboardService::class)->advancesBetween($from, $to);
        $rows = [
            ['indicator' => 'Recettes totales', 'amount' => $t['revenue']],
            ['indicator' => 'Montants remis au propriétaire', 'amount' => $t['remitted']],
            ['indicator' => 'Recettes restant à encaisser', 'amount' => $t['outstanding']],
            ['indicator' => 'Commissions chauffeurs', 'amount' => $t['commission']],
            ['indicator' => 'Part propriétaire', 'amount' => $t['owner_share']],
            ['indicator' => 'Dépenses d\'exploitation', 'amount' => -$t['expenses']],
            ['indicator' => 'Résultat d\'exploitation', 'amount' => $t['owner_result']],
            ['indicator' => 'Avances et prêts accordés (créances, hors charges)', 'amount' => $advances],
            ['indicator' => 'Dettes des chauffeurs à ce jour (créances)', 'amount' => app(DashboardService::class)->debtsTotal()],
            ['indicator' => 'Remboursements d\'emprunts sur la période (trésorerie, hors charges)', 'amount' => -(int) DebtPayment::active()->whereBetween('paid_on', [$from, $to])->sum('amount')],
            ['indicator' => 'Dettes de l\'entreprise à ce jour (créanciers)', 'amount' => -app(DebtSchedule::class)->totalRemaining()],
        ];

        return [[
            'indicator' => ['label' => 'Indicateur', 'type' => 'text'],
            'amount' => ['label' => 'Montant (FCFA)', 'type' => 'money'],
        ], $rows, []];
    }

    private function commissions(string $from, string $to, array $filters): array
    {
        $period = Period::containing($from);
        $payrolls = DriverPayroll::with('driver')->where('period', $period->startDate())->get()->keyBy('driver_id');
        $ids = DailyRevenue::active()->between($period->startDate(), $period->endDate())->distinct()->pluck('driver_id')->merge($payrolls->keys())->unique();

        $rows = Driver::withTrashed()->whereIn('id', $ids)
            ->when($filters['driver_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->orderBy('last_name')->get()
            ->map(function (Driver $d) use ($payrolls, $period) {
                $p = $payrolls->get($d->id);
                $b = $p ? null : $this->payroll->compute($d, $period);

                return [
                    'driver' => $d->fullName(),
                    'revenue' => $p?->gross_revenue ?? $b->grossRevenue,
                    'commission' => $p?->commission_amount ?? $b->commission,
                    'deductions' => $p?->deductions_amount ?? $b->deductions,
                    'net' => $p?->net_amount ?? $b->net,
                    'paid' => $p?->paid_amount ?? 0,
                    'remaining' => $p ? $p->remaining() : $b->net,
                    'status' => $p ? $p->status->label() : 'Prévisionnel',
                ];
            })->all();

        return [[
            'driver' => ['label' => 'Chauffeur', 'type' => 'text'],
            'revenue' => ['label' => 'Recettes', 'type' => 'money'],
            'commission' => ['label' => 'Commission', 'type' => 'money'],
            'deductions' => ['label' => 'Retenues', 'type' => 'money'],
            'net' => ['label' => 'Net', 'type' => 'money'],
            'paid' => ['label' => 'Payé', 'type' => 'money'],
            'remaining' => ['label' => 'Reste', 'type' => 'money'],
            'status' => ['label' => 'Statut', 'type' => 'text'],
        ], $rows, ['driver' => 'Total'] + $this->sumColumns($rows, ['revenue', 'commission', 'deductions', 'net', 'paid', 'remaining'])];
    }

    private function advances(string $from, string $to, array $filters): array
    {
        return $this->transactionsReport($from, $to, $filters, [TransactionType::Advance, TransactionType::Loan, TransactionType::ExceptionalDeduction]);
    }

    private function repayments(string $from, string $to, array $filters): array
    {
        return $this->transactionsReport($from, $to, $filters, [TransactionType::Repayment, TransactionType::PayrollDeduction]);
    }

    private function transactionsReport(string $from, string $to, array $filters, array $types): array
    {
        $rows = DriverTransaction::with('driver', 'authorizer')->effective()->whereIn('type', $types)
            ->whereBetween('date', [$from, $to])
            ->when($filters['driver_id'] ?? null, fn ($q, $id) => $q->where('driver_id', $id))
            ->orderBy('date')->get()
            ->map(fn (DriverTransaction $t) => [
                'date' => $t->date->toDateString(),
                'driver' => $t->driver?->fullName(),
                'type' => $t->type->label(),
                'reason' => $t->reason,
                'authorized_by' => $t->authorizer?->name,
                'amount' => $t->amount,
            ])->all();

        return [[
            'date' => ['label' => 'Date', 'type' => 'date'],
            'driver' => ['label' => 'Chauffeur', 'type' => 'text'],
            'type' => ['label' => 'Type', 'type' => 'text'],
            'reason' => ['label' => 'Motif', 'type' => 'text'],
            'authorized_by' => ['label' => 'Autorisé par', 'type' => 'text'],
            'amount' => ['label' => 'Montant', 'type' => 'money'],
        ], $rows, ['date' => 'Total'] + $this->sumColumns($rows, ['amount'])];
    }

    private function debts(string $from, string $to, array $filters): array
    {
        $rows = Driver::withTrashed()->whereHas('transactions')
            ->when($filters['driver_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->orderBy('last_name')->get()
            ->map(function (Driver $d) {
                $s = $this->ledger->summary($d);

                return [
                    'driver' => $d->fullName(),
                    'advances' => $s['advances_total'],
                    'loans' => $s['loans_total'],
                    'other' => $s['shortfalls_total'] + $s['exceptional_deductions_total'],
                    'repaid' => $s['repayments_total'] + $s['payroll_deductions_total'],
                    'balance' => max(0, $s['balance']),
                ];
            })->filter(fn ($r) => $r['balance'] > 0)->values()->all();

        return [[
            'driver' => ['label' => 'Chauffeur', 'type' => 'text'],
            'advances' => ['label' => 'Avances', 'type' => 'money'],
            'loans' => ['label' => 'Prêts', 'type' => 'money'],
            'other' => ['label' => 'Non remis / retenues', 'type' => 'money'],
            'repaid' => ['label' => 'Remboursé', 'type' => 'money'],
            'balance' => ['label' => 'Dette restante', 'type' => 'money'],
        ], $rows, ['driver' => 'Total'] + $this->sumColumns($rows, ['advances', 'loans', 'other', 'repaid', 'balance'])];
    }

    private function driverPayments(string $from, string $to, array $filters): array
    {
        $rows = DriverPayment::with('driver', 'payroll')->active()->whereBetween('paid_on', [$from, $to])
            ->when($filters['driver_id'] ?? null, fn ($q, $id) => $q->where('driver_id', $id))
            ->orderBy('paid_on')->get()
            ->map(fn (DriverPayment $p) => [
                'date' => $p->paid_on->toDateString(),
                'receipt' => $p->receipt_number,
                'driver' => $p->driver?->fullName(),
                'period' => $p->payroll->period->locale('fr')->translatedFormat('F Y'),
                'method' => $p->method->label(),
                'amount' => $p->amount,
            ])->all();

        return [[
            'date' => ['label' => 'Date', 'type' => 'date'],
            'receipt' => ['label' => 'Reçu', 'type' => 'text'],
            'driver' => ['label' => 'Chauffeur', 'type' => 'text'],
            'period' => ['label' => 'Mois payé', 'type' => 'text'],
            'method' => ['label' => 'Mode', 'type' => 'text'],
            'amount' => ['label' => 'Montant', 'type' => 'money'],
        ], $rows, ['date' => 'Total'] + $this->sumColumns($rows, ['amount'])];
    }

    /**
     * Caisse : entrées réelles (recettes remises, remboursements) et sorties réelles
     * (dépenses, avances / prêts versés, paiements aux chauffeurs), par jour.
     */
    private function cash(string $from, string $to, array $filters): array
    {
        $byDay = fn ($rows, $dateField, $amountField) => $rows->groupBy(fn ($r) => $r->{$dateField}->toDateString())->map->sum($amountField);

        $remitted = $byDay(DailyRevenue::active()->validated()->between($from, $to)->get(), 'date', 'remitted_amount');
        $repaid = $byDay(DriverTransaction::effective()->where('type', TransactionType::Repayment)->whereBetween('date', [$from, $to])->get(), 'date', 'amount');
        $expenses = $byDay(Expense::active()->between($from, $to)->get(), 'date', 'amount');
        $advances = $byDay(DriverTransaction::effective()->whereIn('type', [TransactionType::Advance, TransactionType::Loan])->whereBetween('date', [$from, $to])->get(), 'date', 'amount');
        $payments = $byDay(DriverPayment::active()->whereBetween('paid_on', [$from, $to])->get(), 'paid_on', 'amount');
        $loans = $byDay(DebtPayment::active()->whereBetween('paid_on', [$from, $to])->get(), 'paid_on', 'amount');

        $running = 0;
        $rows = collect(CarbonPeriod::create($from, $to))->map(function ($d) use ($remitted, $repaid, $expenses, $advances, $payments, $loans, &$running) {
            $k = $d->toDateString();
            $in = (int) ($remitted[$k] ?? 0) + (int) ($repaid[$k] ?? 0);
            $out = (int) ($expenses[$k] ?? 0) + (int) ($advances[$k] ?? 0) + (int) ($payments[$k] ?? 0) + (int) ($loans[$k] ?? 0);
            $running += $in - $out;

            return [
                'date' => $k,
                'remitted' => (int) ($remitted[$k] ?? 0),
                'repayments' => (int) ($repaid[$k] ?? 0),
                'expenses' => (int) ($expenses[$k] ?? 0),
                'advances' => (int) ($advances[$k] ?? 0),
                'payments' => (int) ($payments[$k] ?? 0),
                'loans' => (int) ($loans[$k] ?? 0),
                'net' => $in - $out,
                'cumulative' => $running,
            ];
        })->filter(fn ($r) => $r['remitted'] || $r['repayments'] || $r['expenses'] || $r['advances'] || $r['payments'] || $r['loans'])->values()->all();

        return [[
            'date' => ['label' => 'Date', 'type' => 'date'],
            'remitted' => ['label' => 'Recettes remises', 'type' => 'money'],
            'repayments' => ['label' => 'Rembours.', 'type' => 'money'],
            'expenses' => ['label' => 'Dépenses', 'type' => 'money'],
            'advances' => ['label' => 'Avances / prêts', 'type' => 'money'],
            'payments' => ['label' => 'Paiements chauff.', 'type' => 'money'],
            'loans' => ['label' => 'Remb. emprunts', 'type' => 'money'],
            'net' => ['label' => 'Solde du jour', 'type' => 'money'],
            'cumulative' => ['label' => 'Cumul', 'type' => 'money'],
        ], $rows, ['date' => 'Total'] + $this->sumColumns($rows, ['remitted', 'repayments', 'expenses', 'advances', 'payments', 'loans', 'net'])];
    }

    private function businessDebts(string $from, string $to, array $filters): array
    {
        $schedule = app(DebtSchedule::class);
        $rows = BusinessDebt::with('vehicle')->active()->orderBy('started_on')->get()->map(function (BusinessDebt $d) use ($schedule, $from, $to) {
            $s = $schedule->summary($d);

            return [
                'creditor' => $d->creditor,
                'purpose' => $d->purpose.($d->vehicle ? ' ('.$d->vehicle->plate_number.')' : ''),
                'principal' => $d->principal,
                'interest' => $d->interest(),
                'paid' => $s['paid'],
                'paid_period' => (int) $d->payments()->active()->whereBetween('paid_on', [$from, $to])->sum('amount'),
                'remaining' => $s['remaining'],
                'next_due' => $s['next_installment']['due_on'] ?? null,
                'overdue' => $s['overdue_amount'],
            ];
        })->all();

        return [[
            'creditor' => ['label' => 'Créancier', 'type' => 'text'],
            'purpose' => ['label' => 'Objet', 'type' => 'text'],
            'principal' => ['label' => 'Emprunté', 'type' => 'money'],
            'interest' => ['label' => 'Intérêts', 'type' => 'money'],
            'paid' => ['label' => 'Remboursé', 'type' => 'money'],
            'paid_period' => ['label' => 'Remb. période', 'type' => 'money'],
            'remaining' => ['label' => 'Reste dû', 'type' => 'money'],
            'next_due' => ['label' => 'Prochaine éch.', 'type' => 'date'],
            'overdue' => ['label' => 'Impayé', 'type' => 'money'],
        ], $rows, ['creditor' => 'Total'] + $this->sumColumns($rows, ['principal', 'interest', 'paid', 'paid_period', 'remaining', 'overdue'])];
    }

    private function sumColumns(array $rows, array $keys): array
    {
        return collect($keys)->mapWithKeys(fn ($k) => [$k => (int) collect($rows)->sum($k)])->all();
    }
}
