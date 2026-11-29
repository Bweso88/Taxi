<?php

namespace App\Modules\Fleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\Period;
use App\Modules\DriverAccount\Services\DriverLedger;
use App\Modules\Fleet\Actions\SaveDriver;
use App\Modules\Fleet\Http\Requests\DriverRequest;
use App\Modules\Fleet\Http\Resources\AssignmentResource;
use App\Modules\Fleet\Http\Resources\DriverResource;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Reporting\Services\DriverFinancials;
use App\Modules\Reporting\Services\FinanceSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DriverController extends Controller
{
    /** Liste des chauffeurs avec commission du mois et dette restante. */
    public function index(Request $request, FinanceSummary $summary, DriverLedger $ledger): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Driver::class);
        $period = Period::fromString($request->string('period', Period::current()->key()));
        $stats = $summary->perDriver($period->startDate(), $period->endDate());

        $drivers = Driver::with('currentAssignment.vehicle', 'user')
            ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s))
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('first_name', 'like', "%{$s}%")->orWhere('last_name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")))
            ->orderBy('status')->orderBy('last_name')->orderBy('first_name')
            ->get()
            ->each(fn (Driver $d) => $d->stats = [
                ...$stats->get($d->id, ['revenue' => 0, 'remitted' => 0, 'outstanding' => 0, 'commission' => 0, 'days' => 0]),
                'debt' => max(0, $ledger->balance($d)),
            ]);

        return DriverResource::collection($drivers)->additional(['meta' => ['period' => $period->key()]]);
    }

    public function store(DriverRequest $request, SaveDriver $save): DriverResource
    {
        $this->authorize('create', Driver::class);

        return DriverResource::make($save($request->validated())->load('currentAssignment.vehicle', 'user'));
    }

    public function show(Driver $driver): DriverResource
    {
        $this->authorize('view', $driver);

        return DriverResource::make($driver->load('currentAssignment.vehicle', 'user'));
    }

    public function update(DriverRequest $request, Driver $driver, SaveDriver $save): DriverResource
    {
        $this->authorize('update', Driver::class);

        return DriverResource::make($save($request->validated(), $driver)->load('currentAssignment.vehicle', 'user'));
    }

    public function financials(Driver $driver, DriverFinancials $financials): JsonResponse
    {
        $this->authorize('view', $driver);

        return response()->json([
            'data' => $financials->for($driver),
            'history' => $financials->history($driver),
        ]);
    }

    public function assignments(Driver $driver): AnonymousResourceCollection
    {
        $this->authorize('view', $driver);

        return AssignmentResource::collection($driver->assignments()->with('driver', 'vehicle')->get());
    }
}
