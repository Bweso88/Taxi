<?php

namespace App\Modules\Fleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Http\Requests\PeriodRequest;
use App\Modules\Core\Support\Period;
use App\Modules\Fleet\Actions\ChangeVehicleStatus;
use App\Modules\Fleet\Enums\VehicleStatus;
use App\Modules\Fleet\Http\Requests\VehicleRequest;
use App\Modules\Fleet\Http\Requests\VehicleStatusRequest;
use App\Modules\Fleet\Http\Resources\AssignmentResource;
use App\Modules\Fleet\Http\Resources\VehicleResource;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Reporting\Services\FinanceSummary;
use App\Modules\Reporting\Services\VehicleFinancials;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VehicleController extends Controller
{
    /** Liste des taxis avec leurs chiffres du mois (recettes, dépenses, net propriétaire). */
    public function index(Request $request, FinanceSummary $summary): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Vehicle::class);
        $period = Period::fromString($request->string('period', Period::current()->key()));
        $stats = $summary->perVehicle($period->startDate(), $period->endDate());

        $vehicles = Vehicle::with('currentAssignment.driver')
            ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s))
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('plate_number', 'like', "%{$s}%")->orWhere('brand', 'like', "%{$s}%")->orWhere('model', 'like', "%{$s}%")))
            ->orderByRaw("CASE WHEN status = 'sold' THEN 1 ELSE 0 END")
            ->orderBy('plate_number')
            ->get()
            ->each(fn (Vehicle $v) => $v->stats = $stats->get($v->id, [
                'revenue' => 0, 'remitted' => 0, 'outstanding' => 0, 'commission' => 0, 'owner_share' => 0, 'expenses' => 0, 'owner_result' => 0,
            ]));

        return VehicleResource::collection($vehicles)->additional(['meta' => ['period' => $period->key()]]);
    }

    public function store(VehicleRequest $request): VehicleResource
    {
        $this->authorize('create', Vehicle::class);
        $data = $request->safe()->except('photo');
        $data['status'] ??= VehicleStatus::Active->value;
        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store('vehicles', config('taxi.files_disk'));
        }

        return VehicleResource::make(Vehicle::create($data)->load('currentAssignment.driver'));
    }

    public function show(Vehicle $vehicle): VehicleResource
    {
        $this->authorize('view', $vehicle);

        return VehicleResource::make($vehicle->load('currentAssignment.driver'));
    }

    public function update(VehicleRequest $request, Vehicle $vehicle): VehicleResource
    {
        $this->authorize('update', Vehicle::class);
        $data = $request->safe()->except('photo');
        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store('vehicles', config('taxi.files_disk'));
        }
        $vehicle->update($data);

        return VehicleResource::make($vehicle->load('currentAssignment.driver'));
    }

    public function changeStatus(VehicleStatusRequest $request, Vehicle $vehicle, ChangeVehicleStatus $change): VehicleResource
    {
        $this->authorize('changeStatus', Vehicle::class);
        $change($vehicle, VehicleStatus::from($request->input('status')), $request->user(), $request->input('reason'), $request->input('date'));

        return VehicleResource::make($vehicle->load('currentAssignment.driver'));
    }

    /** Un véhicule ayant un historique financier ne peut pas être supprimé (passer au statut « Vendu »). */
    public function destroy(Vehicle $vehicle): Response|JsonResponse
    {
        $this->authorize('delete', $vehicle);
        if ($vehicle->revenues()->exists() || $vehicle->expenses()->exists() || $vehicle->assignments()->exists()) {
            return response()->json(['message' => 'Ce véhicule a un historique : passez-le au statut « Vendu » au lieu de le supprimer.'], 422);
        }
        $vehicle->delete();

        return response()->noContent();
    }

    public function financials(PeriodRequest $request, Vehicle $vehicle, VehicleFinancials $financials): JsonResponse
    {
        $this->authorize('viewAny', Vehicle::class);
        [$from, $to] = $request->range();

        return response()->json(['data' => $financials->for($vehicle, $from, $to)]);
    }

    /** Photo du véhicule (lien signé fourni par VehicleResource). */
    public function photo(Vehicle $vehicle): StreamedResponse
    {
        $disk = Storage::disk(config('taxi.files_disk'));
        abort_unless($vehicle->photo_path && $disk->exists($vehicle->photo_path), 404);

        return $disk->response($vehicle->photo_path);
    }

    public function history(Vehicle $vehicle): JsonResponse
    {
        $this->authorize('viewAny', Vehicle::class);

        return response()->json([
            'assignments' => AssignmentResource::collection($vehicle->assignments()->with('driver', 'vehicle')->get()),
            'downtimes' => $vehicle->downtimes()->get()->map(fn ($d) => [
                'id' => $d->id,
                'starts_on' => $d->starts_on->toDateString(),
                'ends_on' => $d->ends_on?->toDateString(),
                'reason' => $d->reason,
            ]),
        ]);
    }
}
