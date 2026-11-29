<?php

namespace App\Modules\Fleet\Actions;

use App\Modules\Fleet\Enums\DriverStatus;
use App\Modules\Fleet\Enums\VehicleStatus;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\VehicleAssignment;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Affecte un chauffeur à un véhicule. Les affectations en cours du véhicule et du chauffeur
 * sont clôturées la veille : l'historique reste exact pour les calculs passés.
 */
class AssignDriver
{
    public function __invoke(Vehicle $vehicle, Driver $driver, string $startsOn, User $by, ?string $notes = null): VehicleAssignment
    {
        if ($vehicle->status === VehicleStatus::Sold) {
            throw ValidationException::withMessages(['vehicle_id' => 'Ce véhicule est vendu.']);
        }
        if ($driver->status !== DriverStatus::Active) {
            throw ValidationException::withMessages(['driver_id' => 'Ce chauffeur n\'est pas actif.']);
        }

        return DB::transaction(function () use ($vehicle, $driver, $startsOn, $by, $notes) {
            $start = CarbonImmutable::parse($startsOn);
            $open = VehicleAssignment::whereNull('ends_on')
                ->where(fn ($q) => $q->where('vehicle_id', $vehicle->id)->orWhere('driver_id', $driver->id))
                ->lockForUpdate()->get();

            foreach ($open as $assignment) {
                if ($assignment->vehicle_id === $vehicle->id && $assignment->driver_id === $driver->id) {
                    throw ValidationException::withMessages(['driver_id' => 'Ce chauffeur est déjà affecté à ce véhicule.']);
                }
                if ($assignment->starts_on->gte($start)) {
                    throw ValidationException::withMessages(['starts_on' => 'La date doit être postérieure au début de l\'affectation en cours ('.$assignment->starts_on->format('d/m/Y').').']);
                }
                $assignment->update(['ends_on' => $start->subDay()->toDateString()]);
            }

            return VehicleAssignment::create([
                'vehicle_id' => $vehicle->id,
                'driver_id' => $driver->id,
                'starts_on' => $start->toDateString(),
                'assigned_by' => $by->id,
                'notes' => $notes,
            ]);
        });
    }
}
