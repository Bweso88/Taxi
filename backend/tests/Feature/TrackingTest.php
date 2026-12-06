<?php

use App\Modules\Core\Models\Setting;
use App\Modules\Identity\Models\User;
use App\Modules\Tracking\Models\DriverShift;
use App\Modules\Tracking\Models\LocationPoint;
use Laravel\Sanctum\Sanctum;

function point(string $at = '2026-12-15 10:05:00'): array
{
    return ['latitude' => -4.2634, 'longitude' => 15.2429, 'accuracy' => 12, 'recorded_at' => $at];
}

it('est désactivé par défaut : rien n\'est enregistré', function () {
    $driver = driverWithVehicle();
    actingAsDriver($driver);

    $this->getJson('/api/v1/me/tracking')->assertOk()->assertJsonPath('data.enabled', false);
    $this->postJson('/api/v1/me/tracking/consent')->assertForbidden();
    $this->postJson('/api/v1/me/shifts/start')->assertForbidden();
    $this->postJson('/api/v1/me/locations', ['points' => [point()]])->assertForbidden();
    $this->getJson('/api/v1/me')->assertJsonPath('settings.tracking_enabled', false);
    expect(LocationPoint::count())->toBe(0);
});

it('activé : accord du chauffeur, service, positions, puis vue du propriétaire', function () {
    Setting::put(Setting::TRACKING_ENABLED, '1');
    $driver = driverWithVehicle();
    actingAsDriver($driver);

    $this->postJson('/api/v1/me/shifts/start')->assertUnprocessable();      // accord requis
    $this->postJson('/api/v1/me/tracking/consent')->assertOk()->assertJsonPath('data.consented', true);
    $this->postJson('/api/v1/me/shifts/start')->assertOk()->assertJsonPath('data.shift.started_at', fn ($v) => $v !== null);
    $this->postJson('/api/v1/me/locations', ['points' => [point('2026-12-15 10:05:00'), point('2026-12-15 10:10:00')]])
        ->assertCreated()->assertJsonPath('stored', 2);

    actingAsAdmin();
    $this->getJson('/api/v1/tracking/live')->assertOk()
        ->assertJsonPath('data.0.driver.id', $driver->id)
        ->assertJsonPath('data.0.vehicle.plate_number', vehicleOf($driver)->plate_number)
        ->assertJsonPath('data.0.last_position.latitude', -4.2634);
    $this->getJson("/api/v1/tracking/drivers/{$driver->id}/trail?date=2026-12-15")->assertJsonCount(2, 'data.points');

    actingAsDriver($driver);
    $this->postJson('/api/v1/me/shifts/end')->assertOk()->assertJsonPath('data.shift', null);
    $this->postJson('/api/v1/me/locations', ['points' => [point()]])->assertStatus(409);   // hors service
});

it('réserve les positions au propriétaire', function () {
    Setting::put(Setting::TRACKING_ENABLED, '1');
    actingAsManager();
    $this->getJson('/api/v1/tracking/live')->assertForbidden();
    Sanctum::actingAs(User::factory()->create(['role' => 'viewer']), ['viewer']);
    $this->getJson('/api/v1/tracking/live')->assertForbidden();
});

it('désactiver le suivi termine les services en cours', function () {
    Setting::put(Setting::TRACKING_ENABLED, '1');
    $driver = driverWithVehicle();
    $driver->forceFill(['tracking_consent_at' => now()])->save();
    actingAsDriver($driver);
    $this->postJson('/api/v1/me/shifts/start')->assertOk();

    actingAsAdmin();
    $this->patchJson('/api/v1/settings', ['tracking_enabled' => false])->assertOk()->assertJsonPath('data.tracking_enabled', '0');
    expect(DriverShift::whereNull('ended_at')->count())->toBe(0);
});

it('efface les positions de plus de 90 jours', function () {
    $driver = driverWithVehicle();
    $shift = DriverShift::create(['driver_id' => $driver->id, 'started_at' => now()->subDays(100)]);
    LocationPoint::create(['driver_id' => $driver->id, 'driver_shift_id' => $shift->id, 'latitude' => 1, 'longitude' => 1, 'recorded_at' => now()->subDays(95)]);
    LocationPoint::create(['driver_id' => $driver->id, 'driver_shift_id' => $shift->id, 'latitude' => 1, 'longitude' => 1, 'recorded_at' => now()->subDays(10)]);

    $this->artisan('taxi:purge-locations')->assertSuccessful();
    expect(LocationPoint::count())->toBe(1);
});
