<?php

use App\Modules\Core\Support\Period;
use App\Modules\Payroll\Services\PayrollCalculator;
use App\Modules\Reporting\Services\ReportBuilder;

// Date de référence : mardi 15/12/2026.

it('enregistre la remise des enveloppes de la semaine', function () {
    $driver = driverWithVehicle();
    actingAsManager();

    $this->postJson('/api/v1/revenues', [
        'vehicle_id' => vehicleOf($driver)->id, 'period_start' => '2026-12-07', 'date' => '2026-12-13',
        'envelopes' => 6, 'amount' => 270_000, 'remitted_amount' => 270_000,
    ])->assertCreated()
        ->assertJsonPath('data.period_start', '2026-12-07')
        ->assertJsonPath('data.envelopes', 6)
        ->assertJsonPath('data.driver_share', 67_500);

    // Commission et jours travaillés (= enveloppes) dans la paie du mois.
    $b = app(PayrollCalculator::class)->compute($driver, Period::fromString('2026-12'));
    expect($b->commission)->toBe(67_500)->and($b->workedDays)->toBe(6);
});

it('refuse plus d\'enveloppes que de jours, une remise sur deux mois, ou des jours déjà remis', function () {
    $driver = driverWithVehicle();
    actingAsManager();
    $base = ['vehicle_id' => vehicleOf($driver)->id, 'amount' => 100_000, 'remitted_amount' => 100_000];

    $this->postJson('/api/v1/revenues', [...$base, 'period_start' => '2026-12-07', 'date' => '2026-12-13', 'envelopes' => 8])
        ->assertUnprocessable()->assertJsonValidationErrors('envelopes');
    $this->postJson('/api/v1/revenues', [...$base, 'period_start' => '2026-11-30', 'date' => '2026-12-06'])
        ->assertUnprocessable()->assertJsonValidationErrors('period_start');

    $this->postJson('/api/v1/revenues', [...$base, 'period_start' => '2026-12-07', 'date' => '2026-12-13'])->assertCreated();
    $this->postJson('/api/v1/revenues', [...$base, 'date' => '2026-12-10'])                       // jour déjà couvert
        ->assertUnprocessable()->assertJsonValidationErrors('date');
    $this->postJson('/api/v1/revenues', [...$base, 'period_start' => '2026-12-14', 'date' => '2026-12-15'])->assertCreated();
});

it('signale les enveloppes non remises de la semaine écoulée', function () {
    $driver = driverWithVehicle();                // affecté depuis le 01/10
    actingAsAdmin();
    expect(collect($this->getJson('/api/v1/alerts')->json('data'))->where('type', 'missing_revenue')->first()['title'])
        ->toStartWith('Enveloppes non remises');

    revenue($driver, '2026-12-09', 40_000);       // une remise pendant la semaine du 07 au 13
    expect(collect($this->getJson('/api/v1/alerts')->json('data'))->where('type', 'missing_revenue'))->toHaveCount(0);
});

it('formate les dates des rapports (type « date »)', function () {
    foreach (array_keys(ReportBuilder::TYPES) as $type) {
        $table = app(ReportBuilder::class)->build($type, '2026-12-01', '2026-12-31');
        foreach ($table->columns as $column) {
            expect($column['type'])->toBeIn(['text', 'date', 'money', 'number', 'percent']);
        }
    }
});
