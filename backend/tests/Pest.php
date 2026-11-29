<?php

use App\Modules\Fleet\Actions\AssignDriver;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
use App\Modules\Revenue\Actions\RecordRevenue;
use App\Modules\Revenue\Models\DailyRevenue;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        // Date de référence fixe : 15 décembre 2026 (novembre est un mois terminé).
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->seed(DatabaseSeeder::class);
    })
    ->in('Feature', 'Unit');

/*
| Helpers partagés
*/

function admin(): User
{
    return User::factory()->admin()->create();
}

function manager(): User
{
    return User::factory()->manager()->create();
}

function actingAsAdmin(?User $user = null): User
{
    $user ??= admin();
    Sanctum::actingAs($user, ['admin']);

    return $user;
}

function actingAsManager(?User $user = null): User
{
    $user ??= manager();
    Sanctum::actingAs($user, ['manager']);

    return $user;
}

/** Chauffeur avec compte de connexion, affecté à un véhicule depuis le 1er octobre 2026. */
function driverWithVehicle(array $driver = [], array $vehicle = []): Driver
{
    $user = User::factory()->driverRole()->create();
    $d = Driver::factory()->create(['user_id' => $user->id, ...$driver]);
    $v = Vehicle::factory()->create($vehicle);
    app(AssignDriver::class)($v, $d, '2026-10-01', User::factory()->admin()->create());

    return $d->refresh();
}

function actingAsDriver(Driver $driver): User
{
    Sanctum::actingAs($driver->user, ['driver']);

    return $driver->user;
}

function vehicleOf(Driver $driver): Vehicle
{
    return $driver->currentAssignment->vehicle;
}

/** Recette validée. */
function revenue(Driver $driver, string $date, int $amount, ?int $remitted = null): DailyRevenue
{
    return app(RecordRevenue::class)([
        'date' => $date,
        'vehicle_id' => $driver->currentAssignment->vehicle_id,
        'driver_id' => $driver->id,
        'amount' => $amount,
        'remitted_amount' => $remitted ?? $amount,
    ], User::factory()->admin()->create());
}
