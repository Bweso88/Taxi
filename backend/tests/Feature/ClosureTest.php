<?php

use App\Modules\Payroll\Models\DriverPayroll;

it('clôture un mois : valide les paies restantes puis verrouille les opérations', function () {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-12', 200_000);
    actingAsAdmin();

    $this->postJson('/api/v1/closures', ['period' => '2026-11'])->assertCreated()->assertJsonPath('data.summary.revenue', 200_000);
    expect(DriverPayroll::where('driver_id', $driver->id)->count())->toBe(1);

    $this->postJson('/api/v1/revenues', ['date' => '2026-11-20', 'vehicle_id' => vehicleOf($driver)->id, 'amount' => 10_000])
        ->assertUnprocessable()->assertJsonPath('errors.date.0', 'La période de novembre 2026 est clôturée : opération impossible.');
    $this->postJson('/api/v1/closures', ['period' => '2026-11'])->assertUnprocessable();
});

it('refuse de clôturer un mois non terminé ou avec des recettes à valider', function () {
    $driver = driverWithVehicle();
    actingAsAdmin();
    $this->postJson('/api/v1/closures', ['period' => '2026-12'])->assertUnprocessable();

    actingAsDriver($driver);
    $this->travelTo('2026-11-20 18:00');
    $this->postJson('/api/v1/me/revenues', ['date' => '2026-11-20', 'amount' => 30_000])->assertCreated();
    $this->travelTo('2026-12-15');

    actingAsAdmin();
    $this->postJson('/api/v1/closures', ['period' => '2026-11'])->assertUnprocessable()->assertJsonValidationErrors('period');
});

it('verrouille les recettes d\'un chauffeur dont la paie est validée', function () {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-12', 100_000);
    actingAsAdmin();
    $this->postJson('/api/v1/payrolls', ['driver_id' => $driver->id, 'period' => '2026-11'])->assertCreated()->assertJsonPath('data.net', 25_000);

    $this->postJson('/api/v1/revenues', ['date' => '2026-11-13', 'vehicle_id' => vehicleOf($driver)->id, 'amount' => 10_000])->assertUnprocessable();
});

it('enregistre un paiement et fournit un reçu PDF via un lien signé', function () {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-12', 400_000);
    actingAsAdmin();
    $payroll = $this->postJson('/api/v1/payrolls', ['driver_id' => $driver->id, 'period' => '2026-11'])->json('data.id');

    $payment = $this->postJson("/api/v1/payrolls/{$payroll}/payments", ['amount' => 60_000, 'method' => 'airtel_money', 'paid_on' => '2026-12-02'])
        ->assertCreated()->assertJsonPath('data.receipt_number', fn ($n) => str_starts_with($n, 'REC-2026-'))->json('data.id');

    $url = $this->getJson("/api/v1/payments/{$payment}/receipt-link")->json('url');
    $this->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get("/api/v1/payments/{$payment}/receipt")->assertForbidden();

    actingAsDriver($driver);
    $this->getJson('/api/v1/me/finances?period=2026-11')
        ->assertJsonPath('data.payroll.validated', true)->assertJsonPath('data.payroll.paid', 60_000)->assertJsonPath('data.payroll.remaining', 40_000);
});
