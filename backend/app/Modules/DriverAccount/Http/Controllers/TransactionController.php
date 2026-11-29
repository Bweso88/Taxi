<?php

namespace App\Modules\DriverAccount\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\DriverAccount\Actions\CancelTransaction;
use App\Modules\DriverAccount\Actions\RecordTransaction;
use App\Modules\DriverAccount\Actions\ReviewTransaction;
use App\Modules\DriverAccount\Enums\TransactionStatus;
use App\Modules\DriverAccount\Http\Requests\TransactionRequest;
use App\Modules\DriverAccount\Http\Resources\TransactionResource;
use App\Modules\DriverAccount\Models\DriverTransaction;
use App\Modules\DriverAccount\Services\DriverLedger;
use App\Modules\Fleet\Models\Driver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Avances, prêts, remboursements et retenues des chauffeurs (vue du personnel). */
class TransactionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DriverTransaction::class);
        $status = $request->string('status')->toString();

        $transactions = DriverTransaction::with('driver', 'recorder', 'authorizer')
            ->when($request->integer('driver_id'), fn ($q, $id) => $q->where('driver_id', $id))
            ->when($request->string('type')->toString(), fn ($q, $t) => $q->whereIn('type', explode(',', $t)))
            ->when($request->input('from'), fn ($q, $d) => $q->where('date', '>=', $d))
            ->when($request->input('to'), fn ($q, $d) => $q->where('date', '<=', $d))
            ->when($status === 'cancelled', fn ($q) => $q->whereNotNull('cancelled_at'), fn ($q) => $q->active())
            ->when(in_array($status, ['requested', 'approved', 'rejected'], true), fn ($q) => $q->where('status', $status))
            ->latest('date')->latest('id')
            ->paginate(min($request->integer('per_page', 30), 100));

        return TransactionResource::collection($transactions);
    }

    /** Dettes de tous les chauffeurs, avec le détail des créances encore ouvertes. */
    public function debts(DriverLedger $ledger): JsonResponse
    {
        $this->authorize('viewAny', DriverTransaction::class);

        $rows = Driver::withTrashed()->whereHas('transactions')->orderBy('last_name')->get()
            ->map(function (Driver $driver) use ($ledger) {
                $open = $ledger->allocation($driver)->filter(fn ($i) => $i['remaining'] > 0)->values();

                return [
                    'driver' => ['id' => $driver->id, 'name' => $driver->fullName()],
                    'balance' => max(0, $ledger->balance($driver)),
                    'items' => $open->map(fn ($i) => [
                        'id' => $i['transaction']->id,
                        'date' => $i['transaction']->date->toDateString(),
                        'type' => $i['transaction']->type->value,
                        'type_label' => $i['transaction']->type->label(),
                        'amount' => $i['transaction']->amount,
                        'repaid' => $i['repaid'],
                        'remaining' => $i['remaining'],
                        'due_on' => $i['transaction']->due_on?->toDateString(),
                        'reason' => $i['transaction']->reason,
                    ]),
                ];
            })
            ->filter(fn ($row) => $row['balance'] > 0)
            ->values();

        return response()->json([
            'data' => $rows,
            'summary' => [
                'total' => $rows->sum('balance'),
                'drivers' => $rows->count(),
                'pending_requests' => DriverTransaction::active()->where('status', TransactionStatus::Requested)->count(),
            ],
        ]);
    }

    public function store(TransactionRequest $request, RecordTransaction $record): TransactionResource
    {
        $this->authorize('create', DriverTransaction::class);
        $driver = Driver::findOrFail($request->integer('driver_id'));

        return TransactionResource::make($record($driver, $request->validated(), $request->user())->load('driver'));
    }

    public function approve(Request $request, DriverTransaction $transaction, ReviewTransaction $review): TransactionResource
    {
        $this->authorize('review', DriverTransaction::class);
        $data = $request->validate([
            'date' => ['nullable', 'date', 'before_or_equal:today'],
            'amount' => ['nullable', 'integer', 'min:1'],
        ]);

        return TransactionResource::make($review->approve($transaction, $request->user(), $data['date'] ?? null, $data['amount'] ?? null)->load('driver'));
    }

    public function reject(Request $request, DriverTransaction $transaction, ReviewTransaction $review): TransactionResource
    {
        $this->authorize('review', DriverTransaction::class);
        $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        return TransactionResource::make($review->reject($transaction, $request->user(), $request->input('reason'))->load('driver'));
    }

    public function cancel(Request $request, DriverTransaction $transaction, CancelTransaction $cancel): TransactionResource
    {
        $this->authorize('cancel', $transaction);
        $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $cancel($transaction, $request->input('reason'), $request->user());

        return TransactionResource::make($transaction->load('driver'));
    }
}
