<?php

use App\Modules\Reporting\Services\ReportBuilder;

it('fournit le tableau de bord du mois', function () {
    $driver = driverWithVehicle();
    revenue($driver, '2026-12-14', 45_000, remitted: 40_000);
    revenue($driver, '2026-12-15', 50_000);
    actingAsManager();

    $this->getJson('/api/v1/dashboard?period=2026-12')->assertOk()
        ->assertJsonPath('data.kpis.revenue_today', 50_000)
        ->assertJsonPath('data.kpis.revenue_month', 95_000)
        ->assertJsonPath('data.kpis.outstanding_revenue', 5_000)
        ->assertJsonPath('data.kpis.commission_month', 23_750)
        ->assertJsonPath('data.kpis.vehicles_active', 1)
        ->assertJsonCount(7, 'data.charts.revenue_7_days.points')
        ->assertJsonCount(6, 'data.charts.monthly');
});

it('génère les 12 rapports en JSON', function (string $type) {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-12', 100_000, remitted: 90_000);
    actingAsAdmin();

    $this->getJson("/api/v1/reports/{$type}?period=2026-11")->assertOk()->assertJsonStructure(['data' => ['title', 'columns', 'rows']]);
})->with(array_keys(ReportBuilder::TYPES));

it('exporte un rapport en PDF et en Excel via un lien signé', function (string $format, string $mime) {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-12', 100_000);
    actingAsAdmin();

    $url = $this->getJson("/api/v1/reports/vehicle_profitability/link?period=2026-11&format={$format}")->assertOk()->json('url');
    $this->get($url)->assertOk()->assertHeader('content-type', $mime);
})->with([
    ['pdf', 'application/pdf'],
    ['xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
]);
