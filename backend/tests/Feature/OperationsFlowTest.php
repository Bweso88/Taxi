<?php

use App\Modules\Core\Models\AuditLog;
use App\Modules\Expense\Models\ExpenseCategory;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Revenue\Models\DailyRevenue;

it('déclare une recette côté chauffeur puis la fait valider par le gestionnaire', function () {
    $driver = driverWithVehicle(vehicle: ['mileage' => 900]);
    actingAsDriver($driver);

    $id = $this->postJson('/api/v1/me/revenues', ['date' => '2026-12-14', 'amount' => 45_000, 'remitted_amount' => 45_000, 'start_mileage' => 1000, 'end_mileage' => 1185])
        ->assertCreated()->assertJsonPath('data.status', 'declared')->assertJsonPath('data.driver_share', 11_250)
        ->assertJsonPath('data.owner_share', 33_750)->json('data.id');

    // Une recette déclarée ne compte pas encore.
    $this->getJson('/api/v1/me/revenues?period=2026-12')->assertJsonPath('summary.total', 0)->assertJsonPath('summary.pending', 1);

    actingAsManager();
    $this->postJson("/api/v1/revenues/{$id}/validate", ['remitted_amount' => 40_000])
        ->assertOk()->assertJsonPath('data.status', 'validated')->assertJsonPath('data.outstanding', 5_000);

    expect(vehicleOf($driver)->refresh()->mileage)->toBe(1185);
});

it('empêche une double saisie de la même journée', function () {
    $driver = driverWithVehicle();
    actingAsManager();
    $payload = ['date' => '2026-12-10', 'vehicle_id' => vehicleOf($driver)->id, 'amount' => 30_000, 'remitted_amount' => 30_000];

    $this->postJson('/api/v1/revenues', $payload)->assertCreated()->assertJsonPath('data.driver.id', $driver->id);
    $this->postJson('/api/v1/revenues', $payload)->assertUnprocessable()->assertJsonValidationErrors('date');
});

it('refuse un montant remis supérieur à la recette', function () {
    $driver = driverWithVehicle();
    actingAsManager();

    $this->postJson('/api/v1/revenues', ['date' => '2026-12-10', 'vehicle_id' => vehicleOf($driver)->id, 'amount' => 30_000, 'remitted_amount' => 31_000])
        ->assertUnprocessable()->assertJsonValidationErrors('remitted_amount');
});

it('annule une opération au lieu de la supprimer, avec trace', function () {
    $driver = driverWithVehicle();
    $revenue = revenue($driver, '2026-12-05', 50_000);
    actingAsAdmin();

    $this->postJson("/api/v1/revenues/{$revenue->id}/cancel", ['reason' => 'Doublon de saisie'])->assertOk()->assertJsonPath('data.status', 'cancelled');

    expect(DailyRevenue::find($revenue->id))->not->toBeNull()
        ->and(AuditLog::where('auditable_id', $revenue->id)->where('action', 'cancelled')->value('reason'))->toBe('Doublon de saisie');
    $this->getJson('/api/v1/revenues?period=2026-12')->assertJsonPath('summary.revenue', 0);
});

it('soumet les avances saisies par un gestionnaire à la validation du propriétaire', function () {
    $driver = driverWithVehicle();
    actingAsManager();
    $id = $this->postJson('/api/v1/driver-transactions', ['driver_id' => $driver->id, 'type' => 'advance', 'amount' => 30_000, 'date' => '2026-12-05'])
        ->assertCreated()->assertJsonPath('data.status', 'requested')->json('data.id');
    $this->postJson("/api/v1/driver-transactions/{$id}/approve")->assertForbidden();

    actingAsAdmin();
    $this->postJson("/api/v1/driver-transactions/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
    $this->getJson('/api/v1/driver-debts')->assertJsonPath('summary.total', 30_000);
});

it('permet au chauffeur de demander une avance', function () {
    $driver = driverWithVehicle();
    actingAsDriver($driver);

    $this->postJson('/api/v1/me/advance-requests', ['type' => 'advance', 'amount' => 20_000, 'reason' => 'Frais de santé'])
        ->assertCreated()->assertJsonPath('data.status', 'requested');
    $this->postJson('/api/v1/me/advance-requests', ['type' => 'repayment', 'amount' => 20_000, 'reason' => 'x'])->assertUnprocessable();
});

it('refuse un remboursement supérieur à la dette', function () {
    $driver = driverWithVehicle();
    actingAsAdmin();
    $this->postJson('/api/v1/driver-transactions', ['driver_id' => $driver->id, 'type' => 'repayment', 'amount' => 5_000, 'date' => '2026-12-05'])
        ->assertUnprocessable()->assertJsonValidationErrors('amount');
});

it('calcule le montant d\'un plein à partir des litres', function () {
    $vehicle = Vehicle::factory()->create();
    actingAsManager();
    $fuel = ExpenseCategory::where('name', 'Essence')->first();

    $this->postJson('/api/v1/expenses', ['date' => '2026-12-03', 'vehicle_id' => $vehicle->id, 'expense_category_id' => $fuel->id, 'liters' => 40, 'unit_price' => 695])
        ->assertCreated()->assertJsonPath('data.amount', 27_800)->assertJsonPath('data.status', 'pending');
});

it('enregistre le coût d\'une maintenance comme une seule dépense', function () {
    $vehicle = Vehicle::factory()->create(['mileage' => 100_000]);
    actingAsAdmin();

    $this->postJson("/api/v1/vehicles/{$vehicle->id}/maintenance", [
        'type' => 'oil_change', 'performed_on' => '2026-12-01', 'mileage' => 101_000, 'description' => 'Vidange complète', 'cost' => 42_000, 'next_due_mileage' => 101_500,
    ])->assertCreated()->assertJsonPath('data.cost', 42_000);

    $this->getJson('/api/v1/expenses?period=2026-12')->assertJsonPath('summary.total', 42_000)->assertJsonCount(1, 'data');
    // Alerte : la prochaine vidange est à moins de 1 000 km.
    expect(collect($this->getJson('/api/v1/alerts')->json('data'))->pluck('type'))->toContain('maintenance_due');
});

it('historise les immobilisations lors des changements de statut', function () {
    $driver = driverWithVehicle();
    $vehicle = vehicleOf($driver);
    actingAsManager();

    $this->postJson("/api/v1/vehicles/{$vehicle->id}/status", ['status' => 'broken', 'reason' => 'Boîte de vitesses', 'date' => '2026-12-01'])->assertOk();
    $this->travelTo('2026-12-05');
    $this->postJson("/api/v1/vehicles/{$vehicle->id}/status", ['status' => 'active'])->assertOk();

    actingAsAdmin();
    $this->getJson("/api/v1/vehicles/{$vehicle->id}/financials?period=2026-12")->assertJsonPath('data.downtime_days', 5);
});

it('conserve l\'historique des affectations lors d\'un changement de chauffeur', function () {
    $first = driverWithVehicle();
    $vehicle = vehicleOf($first);
    $second = Driver::factory()->create();
    actingAsAdmin();

    $this->postJson("/api/v1/vehicles/{$vehicle->id}/assignments", ['driver_id' => $second->id, 'starts_on' => '2026-12-10'])->assertCreated();

    $history = $this->getJson("/api/v1/vehicles/{$vehicle->id}/history")->json('assignments');
    expect($history)->toHaveCount(2)->and($history[1]['ends_on'])->toBe('2026-12-09');

    // Une recette du 5 décembre est attribuée au premier chauffeur, celle du 12 au second.
    $this->postJson('/api/v1/revenues', ['date' => '2026-12-05', 'vehicle_id' => $vehicle->id, 'amount' => 10_000])->assertJsonPath('data.driver.id', $first->id);
    $this->postJson('/api/v1/revenues', ['date' => '2026-12-12', 'vehicle_id' => $vehicle->id, 'amount' => 10_000])->assertJsonPath('data.driver.id', $second->id);
});
