<?php

namespace App\Modules\Maintenance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fleet\Enums\VehicleStatus;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Maintenance\Actions\RecordInsurance;
use App\Modules\Maintenance\Http\Requests\InsuranceRequest;
use App\Modules\Maintenance\Models\VehicleInsurance;
use App\Modules\Maintenance\Services\OilChangeSchedule;
use App\Modules\Maintenance\Services\ReminderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sous-menus « Vidanges » et « Assurances » de la flotte. */
class ScheduleController extends Controller
{
    /** Calendrier des vidanges mensuelles de chaque taxi. */
    public function oilChanges(OilChangeSchedule $schedule): JsonResponse
    {
        $this->authorize('viewAny', Vehicle::class);

        $rows = Vehicle::with('currentAssignment.driver')->where('status', '!=', VehicleStatus::Sold)->orderBy('plate_number')->get()
            ->map(fn (Vehicle $v) => [
                'vehicle' => $this->vehicle($v),
                'schedule' => $schedule->for($v),
            ])
            ->sortBy(fn ($r) => $r['schedule'] ? $r['schedule']['days_left'] : PHP_INT_MAX)->values();

        return response()->json(['data' => $rows]);
    }

    /** Jour mensuel de vidange d'un taxi (1 à 28 ; vide = pas de calendrier). */
    public function setOilDay(Request $request, Vehicle $vehicle, OilChangeSchedule $schedule): JsonResponse
    {
        $this->authorize('changeStatus', Vehicle::class);
        $data = $request->validate(['oil_change_day' => ['nullable', 'integer', 'min:1', 'max:28']]);

        $vehicle->update([
            'oil_change_day' => $data['oil_change_day'] ?? null,
            'oil_schedule_since' => isset($data['oil_change_day']) ? now()->toDateString() : null,
        ]);

        return response()->json(['data' => ['vehicle' => $this->vehicle($vehicle), 'schedule' => $schedule->for($vehicle)]]);
    }

    /** Assurance en cours de chaque taxi, de la plus urgente à la plus lointaine. */
    public function insurances(): JsonResponse
    {
        $this->authorize('viewAny', Vehicle::class);

        $rows = Vehicle::with('currentAssignment.driver')->where('status', '!=', VehicleStatus::Sold)->orderBy('plate_number')->get()
            ->map(fn (Vehicle $v) => ['vehicle' => $this->vehicle($v), 'insurance' => $this->insurance(ReminderService::currentInsurance($v))])
            ->sortBy(fn ($r) => $r['insurance'] ? $r['insurance']['days_left'] : PHP_INT_MIN)->values();

        return response()->json(['data' => $rows]);
    }

    public function vehicleInsurances(Vehicle $vehicle): JsonResponse
    {
        $this->authorize('viewAny', Vehicle::class);

        return response()->json(['data' => VehicleInsurance::where('vehicle_id', $vehicle->id)->orderByDesc('ends_on')->get()
            ->map(fn ($i) => $this->insurance($i))]);
    }

    public function storeInsurance(InsuranceRequest $request, Vehicle $vehicle, RecordInsurance $record, ReminderService $reminders): JsonResponse
    {
        $this->authorize('changeStatus', Vehicle::class);
        $insurance = $record($vehicle, $request->validated(), $request->user());
        $reminders->run();

        return response()->json(['data' => $this->insurance($insurance)], 201);
    }

    private function vehicle(Vehicle $v): array
    {
        return [
            'id' => $v->id,
            'plate_number' => $v->plate_number,
            'label' => "{$v->brand} {$v->model}",
            'mileage' => $v->mileage,
            'driver' => $v->currentAssignment?->driver?->fullName(),
        ];
    }

    private function insurance(?VehicleInsurance $i): ?array
    {
        if (! $i) {
            return null;
        }
        $days = $i->daysLeft();

        return [
            'id' => $i->id,
            'insurer' => $i->insurer,
            'policy_number' => $i->policy_number,
            'starts_on' => $i->starts_on->toDateString(),
            'ends_on' => $i->ends_on->toDateString(),
            'amount' => $i->amount,
            'notes' => $i->notes,
            'days_left' => $days,
            'status' => $days < 0 ? 'expired' : ($days <= ReminderService::INSURANCE_THRESHOLDS[0] ? 'expiring' : 'valid'),
        ];
    }
}
