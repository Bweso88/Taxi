<?php

use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
use App\Modules\Payroll\Models\DriverPayroll;
use App\Modules\Payroll\Models\MonthlyClosure;
use Database\Seeders\DemoSeeder;
use Laravel\Sanctum\Sanctum;

/*
| Parcourt toutes les routes de lecture avec les données de démonstration (plusieurs
| enregistrements) : détecte erreurs et chargements N+1 (lazy loading interdit en test).
*/

beforeEach(fn () => $this->seed(DemoSeeder::class));

it('répond sur toutes les routes de lecture du personnel', function (string $uri) {
    Sanctum::actingAs(User::where('email', 'demo.proprietaire@taxi-manager.test')->first(), ['admin']);
    $vehicle = Vehicle::first()->id;
    $driver = Driver::first()->id;

    $this->getJson(str_replace(['{vehicle}', '{driver}'], [$vehicle, $driver], $uri))->assertOk();
})->with([
    '/api/v1/me', '/api/v1/users', '/api/v1/settings', '/api/v1/audit-logs',
    '/api/v1/vehicles', '/api/v1/vehicles/{vehicle}', '/api/v1/vehicles/{vehicle}/financials', '/api/v1/vehicles/{vehicle}/history',
    '/api/v1/drivers', '/api/v1/drivers/{driver}', '/api/v1/drivers/{driver}/financials', '/api/v1/drivers/{driver}/assignments',
    '/api/v1/revenues', '/api/v1/revenues?status=declared', '/api/v1/revenues?status=outstanding', '/api/v1/revenues?period=2026-11',
    '/api/v1/expenses', '/api/v1/expenses?vehicle_id=none', '/api/v1/expense-categories',
    '/api/v1/driver-transactions', '/api/v1/driver-transactions?status=requested', '/api/v1/driver-debts',
    '/api/v1/payrolls', '/api/v1/payrolls?period=2026-11', '/api/v1/payrolls/history', '/api/v1/payrolls/preview?driver_id={driver}&period=2026-12',
    '/api/v1/payments', '/api/v1/closures',
    '/api/v1/maintenance', '/api/v1/maintenance/types', '/api/v1/alerts',
    '/api/v1/dashboard', '/api/v1/dashboard?period=2026-11', '/api/v1/dashboard?vehicle_id={vehicle}', '/api/v1/reports',
]);

it('répond sur toutes les routes de l\'espace chauffeur', function (string $uri) {
    $driver = Driver::whereNotNull('user_id')->first();
    Sanctum::actingAs($driver->user, ['driver']);

    $this->getJson($uri)->assertOk();
})->with(['/api/v1/me', '/api/v1/me/dashboard', '/api/v1/me/revenues', '/api/v1/me/revenues?period=2026-11', '/api/v1/me/finances', '/api/v1/me/finances?period=2026-11', '/api/v1/me/vehicle']);

it('génère des données de démonstration cohérentes', function () {
    expect(MonthlyClosure::where('period', '2026-11-01')->exists())->toBeTrue()
        ->and(DriverPayroll::count())->toBe(4);
});
