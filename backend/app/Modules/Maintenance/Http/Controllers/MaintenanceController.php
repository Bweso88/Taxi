<?php

namespace App\Modules\Maintenance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Maintenance\Actions\RecordMaintenance;
use App\Modules\Maintenance\Enums\MaintenanceType;
use App\Modules\Maintenance\Http\Requests\MaintenanceRequest;
use App\Modules\Maintenance\Http\Resources\MaintenanceResource;
use App\Modules\Maintenance\Models\MaintenanceRecord;
use App\Modules\Maintenance\Services\AlertService;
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
        return response()->json(['data' => collect(MaintenanceType::cases())->map(fn ($t) => ['value' => $t->value, 'label' => $t->label()])]);
    }

    public function alerts(Request $request, AlertService $alerts): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403);

        return response()->json(['data' => $alerts->all()]);
    }
}
