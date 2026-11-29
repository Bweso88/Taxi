<?php

use App\Modules\Core\Support\Period;
use App\Modules\DriverAccount\Actions\RecordTransaction;
use App\Modules\DriverAccount\Services\DriverLedger;
use App\Modules\Expense\Actions\RecordExpense;
use App\Modules\Expense\Models\ExpenseCategory;
use App\Modules\Fleet\Enums\PaymentMethod;
use App\Modules\Payroll\Actions\RecordPayment;
use App\Modules\Payroll\Actions\ValidatePayroll;
use App\Modules\Payroll\Enums\PayrollStatus;
use App\Modules\Payroll\Services\PayrollCalculator;
use App\Modules\Reporting\Services\FinanceSummary;
use Illuminate\Validation\ValidationException;

/*
| Les exemples chiffrés du cahier des charges, vérifiés de bout en bout.
*/

function transaction($driver, string $type, int $amount, string $date, ?string $dueOn = null): void
{
    app(RecordTransaction::class)($driver, ['type' => $type, 'amount' => $amount, 'date' => $date, 'due_on' => $dueOn], admin());
}

it('calcule commission, part propriétaire et résultat (exemple §2 : 1 200 000 / 250 000)', function () {
    $driver = driverWithVehicle();
    $vehicle = vehicleOf($driver);
    foreach (range(1, 24) as $day) {
        revenue($driver, sprintf('2026-11-%02d', $day), 50_000);
    }
    $category = ExpenseCategory::where('name', 'Vidange')->first();
    app(RecordExpense::class)(['date' => '2026-11-10', 'vehicle_id' => $vehicle->id, 'expense_category_id' => $category->id, 'amount' => 250_000], admin());

    $totals = app(FinanceSummary::class)->totals('2026-11-01', '2026-11-30');

    expect($totals['revenue'])->toBe(1_200_000)
        ->and($totals['commission'])->toBe(300_000)
        ->and($totals['owner_share'])->toBe(900_000)
        ->and($totals['expenses'])->toBe(250_000)
        ->and($totals['owner_result'])->toBe(650_000);
});

it('ne déduit jamais les dépenses d\'exploitation de la commission du chauffeur', function () {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-05', 400_000);
    $category = ExpenseCategory::where('name', 'Moteur')->first();
    app(RecordExpense::class)(['date' => '2026-11-06', 'vehicle_id' => vehicleOf($driver)->id, 'expense_category_id' => $category->id, 'amount' => 350_000], admin());

    $b = app(PayrollCalculator::class)->compute($driver, Period::fromString('2026-11'));

    expect($b->commission)->toBe(100_000)->and($b->deductions)->toBe(0)->and($b->net)->toBe(100_000);
});

it('suit le compte du chauffeur Jean (exemple §7 : 100 000 avancés, 20 000 remboursés)', function () {
    $jean = driverWithVehicle(['first_name' => 'Jean']);
    transaction($jean, 'advance', 30_000, '2026-11-05');
    transaction($jean, 'advance', 20_000, '2026-11-15');
    transaction($jean, 'loan', 50_000, '2026-11-16');
    transaction($jean, 'repayment', 20_000, '2026-11-20');

    $ledger = app(DriverLedger::class);
    $summary = $ledger->summary($jean);

    expect($summary['advances_total'] + $summary['loans_total'])->toBe(100_000)
        ->and($summary['repayments_total'])->toBe(20_000)
        ->and($ledger->balance($jean))->toBe(80_000);

    // Imputation : le remboursement solde d'abord l'avance la plus ancienne.
    $items = $ledger->allocation($jean);
    expect($items[0]['remaining'])->toBe(10_000)
        ->and($items[1]['remaining'])->toBe(20_000)
        ->and($items[2]['remaining'])->toBe(50_000);
});

it('calcule le net à payer sans déduire deux fois un remboursement (exemple §8 : net 220 000)', function () {
    $driver = driverWithVehicle();
    foreach (range(1, 24) as $day) {
        revenue($driver, sprintf('2026-11-%02d', $day), 50_000);
    }
    transaction($driver, 'advance', 50_000, '2026-11-08');
    transaction($driver, 'loan', 50_000, '2026-11-12');
    transaction($driver, 'repayment', 20_000, '2026-11-25');

    $b = app(PayrollCalculator::class)->compute($driver, Period::fromString('2026-11'));

    expect($b->grossRevenue)->toBe(1_200_000)
        ->and($b->commission)->toBe(300_000)
        ->and($b->deductions)->toBe(80_000)
        ->and($b->net)->toBe(220_000)
        ->and($b->carriedDebt)->toBe(0);
});

it('plafonne la retenue à la commission et reporte le reste de la dette', function () {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-03', 200_000);           // commission 50 000
    transaction($driver, 'loan', 120_000, '2026-11-04');

    $payroll = app(ValidatePayroll::class)($driver, Period::fromString('2026-11'), admin());

    expect($payroll->commission_amount)->toBe(50_000)
        ->and($payroll->deductions_amount)->toBe(50_000)
        ->and($payroll->net_amount)->toBe(0)
        ->and($payroll->carried_debt)->toBe(70_000)
        ->and($payroll->status)->toBe(PayrollStatus::Paid)
        ->and(app(DriverLedger::class)->balance($driver))->toBe(70_000);

    // Le mois suivant, seul le reste (70 000) peut être retenu, une seule fois.
    revenue($driver, '2026-12-02', 400_000);            // commission 100 000
    $december = app(PayrollCalculator::class)->compute($driver, Period::fromString('2026-12'));
    expect($december->deductions)->toBe(70_000)->and($december->net)->toBe(30_000);
});

it('ne retient pas un prêt dont l\'échéance est postérieure au mois', function () {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-03', 400_000);            // commission 100 000
    transaction($driver, 'loan', 60_000, '2026-11-04', dueOn: '2027-01-31');
    transaction($driver, 'advance', 10_000, '2026-11-06');

    $b = app(PayrollCalculator::class)->compute($driver, Period::fromString('2026-11'));

    expect($b->eligibleDebt)->toBe(10_000)->and($b->deductions)->toBe(10_000)
        ->and($b->net)->toBe(90_000)->and($b->carriedDebt)->toBe(60_000);
});

it('transforme les recettes non remises en dette et les retient une seule fois', function () {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-10', 40_000, remitted: 35_000);   // 5 000 non remis
    revenue($driver, '2026-11-11', 60_000);

    $payroll = app(ValidatePayroll::class)($driver, Period::fromString('2026-11'), admin());

    // Commission 25 000 ; retenue du non-remis 5 000.
    expect($payroll->commission_amount)->toBe(25_000)
        ->and($payroll->deductions_amount)->toBe(5_000)
        ->and($payroll->net_amount)->toBe(20_000)
        ->and(app(DriverLedger::class)->balance($driver))->toBe(0);
});

it('respecte le taux historisé sur chaque recette lors d\'un changement de taux', function () {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-02', 100_000);              // 25 %
    $driver->update(['commission_rate' => 30]);
    revenue($driver->refresh(), '2026-11-20', 100_000);   // 30 %

    $b = app(PayrollCalculator::class)->compute($driver, Period::fromString('2026-11'));

    expect($b->commission)->toBe(55_000)->and($b->rates)->toHaveCount(2);
});

it('interdit de payer une commission deux fois et suit les paiements partiels', function () {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-02', 400_000);   // net 100 000
    $payroll = app(ValidatePayroll::class)($driver, Period::fromString('2026-11'), $owner = admin());
    $pay = app(RecordPayment::class);

    $pay($payroll, 60_000, PaymentMethod::MtnMomo, '2026-12-01', 'MP123', $owner);
    expect($payroll->refresh()->status)->toBe(PayrollStatus::PartiallyPaid)->and($payroll->remaining())->toBe(40_000);

    $pay($payroll, 40_000, PaymentMethod::Cash, '2026-12-02', null, $owner);
    expect($payroll->refresh()->status)->toBe(PayrollStatus::Paid);

    $pay($payroll, 1, PaymentMethod::Cash, '2026-12-03', null, $owner);
})->throws(ValidationException::class);

it('refuse de valider deux fois la même rémunération', function () {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-02', 100_000);
    $validate = app(ValidatePayroll::class);
    $validate($driver, Period::fromString('2026-11'), admin());
    $validate($driver, Period::fromString('2026-11'), admin());
})->throws(ValidationException::class);

it('produit la synthèse mensuelle d\'une flotte de trois taxis (exemple : novembre 2026)', function () {
    $drivers = collect(range(1, 3))->map(fn () => driverWithVehicle());
    foreach ($drivers as $driver) {
        foreach (range(1, 24) as $day) {
            revenue($driver, sprintf('2026-11-%02d', $day), 50_000);  // 1 200 000 par taxi
        }
        $category = ExpenseCategory::where('name', 'Essence')->first();
        app(RecordExpense::class)(['date' => '2026-11-15', 'vehicle_id' => vehicleOf($driver)->id, 'expense_category_id' => $category->id, 'amount' => 250_000], admin());
    }
    transaction($drivers[0], 'advance', 150_000, '2026-11-20');

    $t = app(FinanceSummary::class)->totals('2026-11-01', '2026-11-30');

    expect($t['revenue'])->toBe(3_600_000)
        ->and($t['expenses'])->toBe(750_000)
        ->and($t['commission'])->toBe(900_000)
        ->and($t['owner_share'])->toBe(2_700_000)
        ->and($t['owner_result'])->toBe(1_950_000);   // l'avance n'est pas une charge
});
