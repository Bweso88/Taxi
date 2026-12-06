<?php

namespace App\Modules\Tracking\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Tracking\Models\DriverShift;
use App\Modules\Tracking\Services\Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Côté chauffeur : accord, début et fin de service, envoi des positions.
 * Tout est refusé tant que le propriétaire n'a pas activé le suivi.
 */
class DriverTrackingController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        $driver = $this->driver($request);

        return response()->json(['data' => [
            'enabled' => Tracking::enabled(),
            'consented' => $driver->tracking_consent_at !== null,
            'interval_minutes' => Tracking::intervalMinutes(),
            'shift' => $this->shiftData($this->openShift($driver)),
        ]]);
    }

    public function consent(Request $request): JsonResponse
    {
        $driver = $this->enabledDriver($request);
        $driver->forceFill(['tracking_consent_at' => now()])->save();

        return $this->status($request);
    }

    public function start(Request $request): JsonResponse
    {
        $driver = $this->enabledDriver($request);
        if (! $driver->tracking_consent_at) {
            throw ValidationException::withMessages(['tracking' => 'Acceptez d\'abord le suivi de position.']);
        }
        if (! $this->openShift($driver)) {
            DriverShift::create(['driver_id' => $driver->id, 'vehicle_id' => $driver->currentAssignment?->vehicle_id, 'started_at' => now()]);
        }

        return $this->status($request);
    }

    public function end(Request $request): JsonResponse
    {
        $driver = $this->driver($request);
        $this->openShift($driver)?->update(['ended_at' => now()]);

        return $this->status($request);
    }

    /** Positions envoyées par lot (l'app les garde si le réseau manque, puis les renvoie). */
    public function locations(Request $request): JsonResponse
    {
        $driver = $this->enabledDriver($request);
        $shift = $this->openShift($driver);
        if (! $shift) {
            abort(409, 'Aucun service en cours : la position n\'est pas enregistrée.');
        }
        $data = $request->validate([
            'points' => ['required', 'array', 'min:1', 'max:200'],
            'points.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'points.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'points.*.accuracy' => ['nullable', 'numeric', 'min:0'],
            'points.*.speed' => ['nullable', 'numeric'],
            'points.*.recorded_at' => ['required', 'date'],
        ]);

        $rows = collect($data['points'])
            // Seules les positions prises pendant le service sont gardées.
            ->filter(fn ($p) => now()->parse($p['recorded_at'])->gte($shift->started_at->copy()->subMinute()))
            ->map(fn ($p) => [
                'driver_id' => $driver->id,
                'driver_shift_id' => $shift->id,
                'latitude' => $p['latitude'],
                'longitude' => $p['longitude'],
                'accuracy' => $p['accuracy'] ?? null,
                'speed' => $p['speed'] ?? null,
                'recorded_at' => now()->parse($p['recorded_at']),
                'created_at' => now(),
            ])->values();
        $shift->points()->insert($rows->all());

        return response()->json(['stored' => $rows->count()], 201);
    }

    private function driver(Request $request): Driver
    {
        $driver = $request->user()->driver;
        abort_unless($request->user()->isDriver() && $driver, 403, 'Espace réservé aux chauffeurs.');

        return $driver;
    }

    private function enabledDriver(Request $request): Driver
    {
        $driver = $this->driver($request);
        abort_unless(Tracking::enabled(), 403, 'Le suivi de position n\'est pas activé.');

        return $driver;
    }

    private function openShift(Driver $driver): ?DriverShift
    {
        return DriverShift::where('driver_id', $driver->id)->whereNull('ended_at')->latest('started_at')->first();
    }

    private function shiftData(?DriverShift $shift): ?array
    {
        return $shift ? ['id' => $shift->id, 'started_at' => $shift->started_at->toIso8601String()] : null;
    }
}
