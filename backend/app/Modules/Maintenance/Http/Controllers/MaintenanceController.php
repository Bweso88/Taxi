<?php

namespace App\Modules\Maintenance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Http\Requests\PeriodRequest;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Maintenance\Actions\RecordMaintenance;
use App\Modules\Maintenance\Enums\MaintenanceSystem;
use App\Modules\Maintenance\Enums\MaintenanceType;
use App\Modules\Maintenance\Http\Requests\MaintenanceRequest;
use App\Modules\Maintenance\Http\Resources\MaintenanceResource;
use App\Modules\Maintenance\Models\MaintenanceRecord;
use App\Modules\Maintenance\Services\AlertService;
use App\Modules\Maintenance\Services\MaintenanceSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MaintenanceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Vehicle::class);

        return MaintenanceResource::collection(MaintenanceRecord::with('vehicle', 'expense')
            ->when($request->integer('vehicle_id'), fn ($q, $id) => $q->where('vehicle_id', $id))
            ->latest('performed_on')->latest('id')->paginate(50));
    }

    public function store(MaintenanceRequest $request, Vehicle $vehicle, RecordMaintenance $record): MaintenanceResource
    {
        $this->authorize('changeStatus', Vehicle::class);

        return MaintenanceResource::make($record($vehicle, $request->validated(), $request->user())->load('vehicle', 'expense'));
    }

    public function types(): JsonResponse
    {
        return response()->json([
            'data' => collect(MaintenanceType::cases())->map(fn ($t) => ['value' => $t->value, 'label' => $t->label(), 'default_system' => $t->defaultSystem()->value]),
            'systems' => collect(MaintenanceSystem::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()]),
        ]);
    }

    /** Analyse des réparations de la période (système, pièces, pièces rachetées). */
    public function summary(PeriodRequest $request, MaintenanceSummary $summary): JsonResponse
    {
        $this->authorize('viewAny', Vehicle::class);
        [$from, $to] = $request->range();

        return response()->json(['data' => $summary->for($from, $to, $request->filters()['vehicle_id'] ?? null)]);
    }

    public function alerts(Request $request, AlertService $alerts): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403);

        return response()->json(['data' => $alerts->forUser($request->user())]);
    }

    /** Masque des alertes pour l'utilisateur (sans rien effacer des données). */
    public function dismissAlerts(Request $request, AlertService $alerts): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403);
        $data = $request->validate(['keys' => ['required', 'array', 'max:500'], 'keys.*' => ['string', 'size:40']]);

        return response()->json(['dismissed' => $alerts->dismiss($request->user(), $data['keys'])]);
    }

    /** Réaffiche toutes les alertes masquées par l'utilisateur. */
    public function restoreAlerts(Request $request, AlertService $alerts): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403);
        $alerts->restore($request->user());

        return response()->json(['data' => $alerts->forUser($request->user())]);
    }
}
