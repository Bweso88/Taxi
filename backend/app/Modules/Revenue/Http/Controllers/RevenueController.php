<?php

namespace App\Modules\Revenue\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Http\Requests\PeriodRequest;
use App\Modules\Reporting\Services\FinanceSummary;
use App\Modules\Revenue\Actions\CancelRevenue;
use App\Modules\Revenue\Actions\RecordRevenue;
use App\Modules\Revenue\Actions\RemitRevenue;
use App\Modules\Revenue\Actions\UpdateRevenue;
use App\Modules\Revenue\Actions\ValidateRevenue;
use App\Modules\Revenue\Http\Requests\RevenueRequest;
use App\Modules\Revenue\Http\Resources\RevenueResource;
use App\Modules\Revenue\Models\DailyRevenue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RevenueController extends Controller
{
    /** Recettes filtrées (période, véhicule, chauffeur, statut) avec totaux de la sélection. */
    public function index(PeriodRequest $request, FinanceSummary $summary): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DailyRevenue::class);
        [$from, $to] = $request->range();
        $status = $request->string('status')->toString();

        $revenues = DailyRevenue::with('vehicle', 'driver', 'recorder')
            ->between($from, $to)
            ->when($request->filters()['vehicle_id'] ?? null, fn ($q, $id) => $q->where('vehicle_id', $id))
            ->when($request->filters()['driver_id'] ?? null, fn ($q, $id) => $q->where('driver_id', $id))
            ->when($status === 'cancelled', fn ($q) => $q->whereNotNull('cancelled_at'))
            ->when($status !== 'cancelled', fn ($q) => $q->active())
            ->when(in_array($status, ['declared', 'validated'], true), fn ($q) => $q->where('status', $status))
            ->when($status === 'outstanding', fn ($q) => $q->whereColumn('remitted_amount', '<', 'amount')->whereNull('shortfall_transferred_at'))
            ->latest('date')->latest('id')
            ->paginate(min($request->integer('per_page', 30), 100));

        return RevenueResource::collection($revenues)->additional(['summary' => $summary->totals($from, $to, $request->filters())]);
    }

    public function store(RevenueRequest $request, RecordRevenue $record): RevenueResource
    {
        $this->authorize('create', DailyRevenue::class);

        return RevenueResource::make($record($request->validated(), $request->user())->load('vehicle', 'driver'));
    }

    public function show(DailyRevenue $revenue): RevenueResource
    {
        $this->authorize('view', $revenue);

        return RevenueResource::make($revenue->load('vehicle', 'driver', 'recorder'));
    }

    public function update(RevenueRequest $request, DailyRevenue $revenue, UpdateRevenue $update): RevenueResource
    {
        $this->authorize('update', $revenue);

        return RevenueResource::make($update($revenue, $request->validated())->load('vehicle', 'driver'));
    }

    public function validateRevenue(Request $request, DailyRevenue $revenue, ValidateRevenue $validate): RevenueResource
    {
        $this->authorize('validate', DailyRevenue::class);
        $data = $request->validate([
            'amount' => ['sometimes', 'integer', 'min:0'],
            'remitted_amount' => ['sometimes', 'integer', 'min:0'],
        ]);

        return RevenueResource::make($validate($revenue, $request->user(), $data)->load('vehicle', 'driver'));
    }

    public function remit(Request $request, DailyRevenue $revenue, RemitRevenue $remit): RevenueResource
    {
        $this->authorize('remit', DailyRevenue::class);
        $request->validate(['amount' => ['required', 'integer', 'min:1']]);

        return RevenueResource::make($remit($revenue, $request->integer('amount'))->load('vehicle', 'driver'));
    }

    public function cancel(Request $request, DailyRevenue $revenue, CancelRevenue $cancel): RevenueResource
    {
        $this->authorize('cancel', $revenue);
        $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $cancel($revenue, $request->input('reason'), $request->user());

        return RevenueResource::make($revenue->load('vehicle', 'driver'));
    }
}
