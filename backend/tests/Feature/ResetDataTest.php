<?php

use App\Modules\Core\Actions\ResetOperationalData;
use App\Modules\Expense\Models\ExpenseCategory;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\VehicleAssignment;
use App\Modules\Identity\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;

it('efface toute l\'activité mais conserve taxis, chauffeurs, affectations en cours et comptes', function () {
    $owner = User::factory()->admin()->create(['email' => 'vrai.proprietaire@example.com']);
    $this->seed(DemoSeeder::class);
    $vehicles = Vehicle::count();
    $drivers = Driver::count();
    $current = VehicleAssignment::whereNull('ends_on')->count();
    $categories = ExpenseCategory::count();

    $this->artisan('taxi:reset-data')->expectsConfirmation('Confirmer l\'effacement définitif ?', 'yes')->assertSuccessful();

    foreach (ResetOperationalData::TABLES as $table) {
        if ($table !== 'audit_logs') {
            expect(DB::table($table)->count())->toBe(0, $table);
        }
    }
    expect(Vehicle::count())->toBe($vehicles)
        ->and(Driver::count())->toBe($drivers)
        ->and(VehicleAssignment::count())->toBe($current)
        ->and(ExpenseCategory::count())->toBe($categories)
        ->and(User::where('role', 'driver')->count())->toBe($drivers)              // connexion des chauffeurs
        ->and(User::where('email', 'like', '%@taxi-manager.test')->count())->toBe(0) // démo supprimée
        ->and($owner->fresh())->not->toBeNull()
        ->and(DB::table('audit_logs')->where('action', 'reset')->count())->toBe(1);

    // L'application fonctionne normalement après la remise à zéro.
    actingAsAdmin($owner);
    $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('data.kpis.revenue_month', 0)->assertJsonPath('data.kpis.vehicles_total', $vehicles);
});

it('garde les comptes de démonstration s\'il n\'y a pas d\'autre propriétaire', function () {
    $this->seed(DemoSeeder::class);
    User::where('role', 'admin')->where('email', 'not like', '%@taxi-manager.test')->delete();

    $this->artisan('taxi:reset-data', ['--force' => true])->assertSuccessful();

    expect(User::where('email', 'demo.proprietaire@taxi-manager.test')->exists())->toBeTrue();
});

it('n\'efface rien sans confirmation', function () {
    $this->seed(DemoSeeder::class);
    $revenues = DB::table('daily_revenues')->count();

    $this->artisan('taxi:reset-data')->expectsConfirmation('Confirmer l\'effacement définitif ?', 'no')->assertFailed();

    expect(DB::table('daily_revenues')->count())->toBe($revenues);
});
