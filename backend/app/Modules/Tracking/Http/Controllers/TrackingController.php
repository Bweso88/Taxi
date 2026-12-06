<?php

namespace App\Modules\Tracking\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Tracking\Models\DriverShift;
use App\Modules\Tracking\Models\LocationPoint;
use App\Modules\Tracking\Services\Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Côté propriétaire : taxis en service et trajets. Réservé au propriétaire (données personnelles). */
class TrackingController extends Controller
{
    public function live(Request $request): JsonResponse
    {
        $this->authorizeOwner($request);

        $shifts = DriverShift::with('driver', 'vehicle')->whereNull('ended_at')->get();
        $last = LocationPoint::whereIn('driver_shift_id', $shifts->pluck('id'))
            ->orderByDesc('recorded_at')->get()->unique('driver_shift_id')->keyBy('driver_shift_id');

        return response()->json([
            'enabled' => Tracking::enabled(),
            'data' => $shifts->map(fn (DriverShift $s) => [
                'driver' => ['id' => $s->driver_id, 'name' => $s->driver?->fullName(), 'phone' => $s->driver?->phone],
                'vehicle' => $s->vehicle ? ['id' => $s->vehicle_id, 'plate_number' => $s->vehicle->plate_number] : null,
                'started_at' => $s->started_at->toIso8601String(),
                'last_position' => ($p = $last->get($s->id)) ? [
                    'latitude' => $p->latitude, 'longitude' => $p->longitude, 'accuracy' => $p->accuracy,
                    'recorded_at' => $p->recorded_at->toIso8601String(),
                ] : null,
            ])->sortBy('driver.name')->values(),
        ]);
    }

    /** Trajet d'un chauffeur pour une journée. */
    public function trail(Request $request, Driver $driver): JsonResponse
    {
        $this->authorizeOwner($request);
        $date = $request->validate(['date' => ['nullable', 'date']])['date'] ?? now()->toDateString();

        $points = LocationPoint::where('driver_id', $driver->id)
            ->whereBetween('recorded_at', [now()->parse($date)->startOfDay(), now()->parse($date)->endOfDay()])
            ->orderBy('recorded_at')->get(['latitude', 'longitude', 'recorded_at']);

        return response()->json(['data' => [
            'driver' => ['id' => $driver->id, 'name' => $driver->fullName()],
            'date' => $date,
            'points' => $points->map(fn ($p) => ['latitude' => $p->latitude, 'longitude' => $p->longitude, 'recorded_at' => $p->recorded_at->toIso8601String()]),
        ]]);
    }

    private function authorizeOwner(Request $request): void
    {
        abort_unless($request->user()->isAdmin(), 403, 'Les positions des chauffeurs sont réservées au propriétaire.');
    }
}
