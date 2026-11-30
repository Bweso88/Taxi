<?php

use App\Modules\Expense\Models\Expense;
use App\Modules\Expense\Models\ExpenseCategory;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
use App\Modules\Payroll\Models\DriverPayroll;
use Laravel\Sanctum\Sanctum;

function actingAsViewer(): User
{
    $user = User::factory()->create(['role' => 'viewer']);
    Sanctum::actingAs($user, ['viewer']);

    return $user;
}

it('permet au lecteur de tout consulter', function (string $uri) {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-12', 100_000);
    actingAsViewer();

    $this->getJson(str_replace(['{vehicle}', '{driver}'], [vehicleOf($driver)->id, $driver->id], $uri))->assertOk();
})->with([
    '/api/v1/dashboard', '/api/v1/vehicles', '/api/v1/vehicles/{vehicle}/financials', '/api/v1/drivers',
    '/api/v1/drivers/{driver}/financials', '/api/v1/revenues', '/api/v1/expenses', '/api/v1/driver-debts',
    '/api/v1/payrolls?period=2026-11', '/api/v1/maintenance/summary', '/api/v1/alerts', '/api/v1/reports/repairs',
]);

it('interdit toute saisie au lecteur', function (string $method, string $uri, array $payload) {
    $driver = driverWithVehicle();
    $revenue = revenue($driver, '2026-11-12', 100_000);
    actingAsViewer();
    $uri = str_replace(['{vehicle}', '{driver}', '{revenue}'], [vehicleOf($driver)->id, $driver->id, $revenue->id], $uri);
    $payload = array_map(fn ($v) => $v === '{vehicle}' ? vehicleOf($driver)->id : ($v === '{driver}' ? $driver->id : $v), $payload);

    $this->json($method, $uri, $payload)->assertForbidden();
})->with([
    ['POST', '/api/v1/revenues', ['date' => '2026-12-01', 'vehicle_id' => '{vehicle}', 'amount' => 1000]],
    ['POST', '/api/v1/revenues/{revenue}/cancel', ['reason' => 'test lecteur']],
    ['POST', '/api/v1/revenues/{revenue}/remit', ['amount' => 100]],
    ['POST', '/api/v1/expenses', ['date' => '2026-12-01', 'expense_category_id' => 1, 'amount' => 1000]],
    ['POST', '/api/v1/driver-transactions', ['driver_id' => '{driver}', 'type' => 'advance', 'amount' => 1000, 'date' => '2026-12-01']],
    ['POST', '/api/v1/vehicles', ['plate_number' => 'X', 'brand' => 'X', 'model' => 'X', 'fuel_type' => 'essence']],
    ['POST', '/api/v1/vehicles/{vehicle}/status', ['status' => 'broken']],
    ['POST', '/api/v1/vehicles/{vehicle}/maintenance', ['type' => 'repair', 'performed_on' => '2026-12-01', 'description' => 'x']],
    ['POST', '/api/v1/payrolls', ['driver_id' => '{driver}', 'period' => '2026-11']],
    ['POST', '/api/v1/closures', ['period' => '2026-11']],
    ['PATCH', '/api/v1/settings', ['default_commission_rate' => 30]],
    ['POST', '/api/v1/users', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'secret123', 'role' => 'admin']],
]);

it('voit le salaire et le reste à payer de chaque chauffeur', function () {
    $driver = driverWithVehicle();
    revenue($driver, '2026-11-12', 400_000);
    actingAsAdmin();
    $payroll = $this->postJson('/api/v1/payrolls', ['driver_id' => $driver->id, 'period' => '2026-11'])->json('data.id');
    $this->postJson("/api/v1/payrolls/{$payroll}/payments", ['amount' => 30_000, 'method' => 'cash', 'paid_on' => '2026-12-02']);

    actingAsViewer();
    $this->getJson('/api/v1/payrolls?period=2026-11')
        ->assertJsonPath('data.0.payroll.commission', 100_000)
        ->assertJsonPath('data.0.payroll.paid', 30_000)
        ->assertJsonPath('data.0.payroll.remaining', 70_000);
    expect(DriverPayroll::count())->toBe(1);
});

it('le propriétaire peut créer un compte lecteur', function () {
    actingAsAdmin();
    $this->postJson('/api/v1/users', ['name' => 'Associé', 'email' => 'associe@example.com', 'password' => 'secret123', 'role' => 'viewer'])
        ->assertCreated()->assertJsonPath('data.role_label', 'Lecteur')->assertJsonPath('data.can_operate', false);
});

it('analyse les réparations : systèmes, pièces et pièces rachetées', function () {
    $vehicle = Vehicle::factory()->create();
    $other = Vehicle::factory()->create();
    actingAsAdmin();
    $repair = fn (Vehicle $v, string $date, array $data) => $this->postJson("/api/v1/vehicles/{$v->id}/maintenance", [
        'performed_on' => $date, 'description' => 'Intervention', ...$data,
    ])->assertCreated();

    $repair($vehicle, '2026-09-10', ['type' => 'battery', 'part_name' => 'Batterie 70Ah', 'cost' => 55_000]);
    $repair($vehicle, '2026-12-05', ['type' => 'battery', 'part_name' => 'batterie  70ah', 'cost' => 57_000]);
    $repair($vehicle, '2026-12-06', ['type' => 'repair', 'system' => 'electrical', 'part_name' => 'Alternateur', 'cost' => 120_000]);
    $repair($other, '2026-12-07', ['type' => 'part_replacement', 'part_name' => 'Plaquettes de frein', 'quantity' => 2, 'cost' => 36_000]);
    $repair($other, '2026-12-08', ['type' => 'repair', 'system' => 'bodywork', 'description' => 'Rétroviseur', 'cost' => 25_000]);

    actingAsViewer();
    $data = $this->getJson('/api/v1/maintenance/summary?period=2026-12')->assertOk()->json('data');

    expect($data['count'])->toBe(4)
        ->and($data['total_cost'])->toBe(238_000)
        ->and(collect($data['by_system'])->pluck('cost', 'system')->all())
        ->toBe(['mechanical' => 36_000, 'electrical' => 177_000, 'bodywork' => 25_000]);

    // La batterie achetée en septembre puis en décembre est signalée (même véhicule, nom normalisé).
    expect($data['repeated_parts'])->toHaveCount(1)
        ->and($data['repeated_parts'][0]['times'])->toBe(2)
        ->and($data['repeated_parts'][0]['total_cost'])->toBe(112_000)
        ->and($data['repeated_parts'][0]['dates'])->toBe(['2026-09-10', '2026-12-05']);

    $pads = collect($data['parts'])->firstWhere('part', 'Plaquettes de frein');
    expect($pads['quantity'])->toBe(2)->and($pads['average_unit_price'])->toBe(18_000);

    // Le coût de l'alternateur est classé en dépense « Électricité ».
    expect(ExpenseCategory::find(Expense::where('amount', 120_000)->value('expense_category_id'))->name)->toBe('Électricité');
});
