<?php

namespace App\Modules\Revenue\Actions;

use App\Modules\Core\Support\PeriodLock;
use App\Modules\Fleet\Enums\VehicleStatus;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\VehicleAssignment;
use App\Modules\Identity\Models\User;
use App\Modules\Revenue\Enums\RevenueStatus;
use App\Modules\Revenue\Models\DailyRevenue;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre la recette d'une journée. Saisie par le personnel : recette validée d'office.
 * Déclaration par le chauffeur : statut « à valider ».
 *
 * Sans chauffeur précisé, on retient celui affecté au véhicule à cette date (historique).
 * Le taux de commission du chauffeur est figé sur la recette.
 */
class RecordRevenue
{
    public function __invoke(array $data, User $by, RevenueStatus $status = RevenueStatus::Validated): DailyRevenue
    {
        $vehicle = Vehicle::findOrFail($data['vehicle_id']);
        if ($vehicle->status === VehicleStatus::Sold) {
            throw ValidationException::withMessages(['vehicle_id' => 'Ce véhicule est vendu.']);
        }

        $driverId = $data['driver_id'] ?? $this->assignedDriverId($vehicle, $data['date']);
        if (! $driverId) {
            throw ValidationException::withMessages(['driver_id' => 'Aucun chauffeur n\'est affecté à ce véhicule à cette date : précisez le chauffeur.']);
        }
        $driver = Driver::findOrFail($driverId);

        PeriodLock::assertOpen($data['date'], $driver->id);

        $remitted = (int) ($data['remitted_amount'] ?? 0);
        if ($remitted > (int) $data['amount']) {
            throw ValidationException::withMessages(['remitted_amount' => 'Le montant remis ne peut pas dépasser la recette.']);
        }

        return DB::transaction(function () use ($data, $by, $status, $vehicle, $driver, $remitted) {
            $duplicate = DailyRevenue::active()
                ->where('vehicle_id', $vehicle->id)->where('driver_id', $driver->id)
                ->whereDate('date', $data['date'])->lockForUpdate()->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['date' => 'Une recette existe déjà pour ce chauffeur, ce véhicule et cette date.']);
            }

            $revenue = new DailyRevenue([
                'date' => $data['date'],
                'vehicle_id' => $vehicle->id,
                'driver_id' => $driver->id,
                'amount' => (int) $data['amount'],
                'remitted_amount' => $remitted,
                'commission_rate' => $driver->effectiveCommissionRate(),
                'start_mileage' => $data['start_mileage'] ?? null,
                'end_mileage' => $data['end_mileage'] ?? null,
                'comment' => $data['comment'] ?? null,
                'status' => $status,
                'recorded_by' => $by->id,
            ]);
            if ($status === RevenueStatus::Validated) {
                $revenue->forceFill(['validated_by' => $by->id, 'validated_at' => now()]);
            }
            $revenue->save();

            if (($data['end_mileage'] ?? 0) > $vehicle->mileage) {
                $vehicle->update(['mileage' => $data['end_mileage']]);
            }

            return $revenue;
        });
    }

    private function assignedDriverId(Vehicle $vehicle, string $date): ?int
    {
        return VehicleAssignment::where('vehicle_id', $vehicle->id)
            ->where('starts_on', '<=', $date)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $date))
            ->value('driver_id');
    }
}
