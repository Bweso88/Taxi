<?php

namespace App\Modules\Fleet\Actions;

use App\Modules\Fleet\Enums\VehicleStatus;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\VehicleDowntime;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Changement de statut d'un véhicule. Passer en panne / maintenance / immobilisé ouvre une
 * période d'immobilisation ; revenir en activité la clôture (jours d'immobilisation exacts).
 */
class ChangeVehicleStatus
{
    public function __invoke(Vehicle $vehicle, VehicleStatus $status, User $by, ?string $reason = null, ?string $date = null): Vehicle
    {
        $date ??= now()->toDateString();

        return DB::transaction(function () use ($vehicle, $status, $by, $reason, $date) {
            $open = $vehicle->downtimes()->whereNull('ends_on')->first();

            if ($status->isDowntime() && ! $open) {
                VehicleDowntime::create([
                    'vehicle_id' => $vehicle->id,
                    'starts_on' => $date,
                    'reason' => $reason ?: $status->label(),
                    'recorded_by' => $by->id,
                ]);
            }
            if (! $status->isDowntime() && $open) {
                $open->update(['ends_on' => max($date, $open->starts_on->toDateString())]);
            }
            if ($status === VehicleStatus::Sold) {
                $vehicle->currentAssignment?->update(['ends_on' => $date]);
            }

            $vehicle->update(['status' => $status]);

            return $vehicle;
        });
    }
}
