<?php

namespace App\Modules\Expense\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Http\Requests\PeriodRequest;
use App\Modules\Expense\Actions\ApproveExpense;
use App\Modules\Expense\Actions\CancelExpense;
use App\Modules\Expense\Actions\RecordExpense;
use App\Modules\Expense\Enums\ExpenseGroup;
use App\Modules\Expense\Http\Requests\ExpenseRequest;
use App\Modules\Expense\Http\Resources\ExpenseResource;
use App\Modules\Expense\Models\Expense;
use App\Modules\Expense\Models\ExpenseCategory;
use App\Modules\Reporting\Services\FinanceSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController extends Controller
{
    public function index(PeriodRequest $request, FinanceSummary $summary): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Expense::class);
        [$from, $to] = $request->range();
        $status = $request->string('status')->toString();
        $vehicle = $request->input('vehicle_id');

        $expenses = Expense::with('vehicle', 'category', 'recorder', 'maintenanceRecord')
            ->between($from, $to)
            ->when($vehicle === 'none', fn ($q) => $q->whereNull('vehicle_id'))
            ->when(is_numeric($vehicle), fn ($q) => $q->where('vehicle_id', $vehicle))
            ->when($request->string('group')->toString(), fn ($q, $g) => $q->whereHas('category', fn ($c) => $c->where('group', $g)))
            ->when($status === 'cancelled', fn ($q) => $q->whereNotNull('cancelled_at'), fn ($q) => $q->active())
            ->when($status === 'pending', fn ($q) => $q->whereNull('approved_at'))
            ->latest('date')->latest('id')
            ->paginate(min($request->integer('per_page', 30), 100));

        $filters = is_numeric($vehicle) ? ['vehicle_id' => (int) $vehicle] : [];

        return ExpenseResource::collection($expenses)->additional(['summary' => [
            'total' => $summary->totals($from, $to, $filters)['expenses'],
            'by_group' => collect(ExpenseGroup::cases())->map(fn ($g) => [
                'group' => $g->value,
                'label' => $g->label(),
                'total' => (int) ($summary->expensesByGroup($from, $to, $filters)[$g->value] ?? 0),
            ]),
        ]]);
    }

    public function store(ExpenseRequest $request, RecordExpense $record): ExpenseResource
    {
        $this->authorize('create', Expense::class);
        $expense = $record($request->safe()->except('receipt'), $request->user(), $request->file('receipt'));

        return ExpenseResource::make($expense->load('vehicle', 'category'));
    }

    public function show(Expense $expense): ExpenseResource
    {
        $this->authorize('view', $expense);

        return ExpenseResource::make($expense->load('vehicle', 'category', 'recorder', 'maintenanceRecord'));
    }

    public function approve(Request $request, Expense $expense, ApproveExpense $approve): ExpenseResource
    {
        $this->authorize('approve', Expense::class);

        return ExpenseResource::make($approve($expense, $request->user())->load('vehicle', 'category'));
    }

    public function cancel(Request $request, Expense $expense, CancelExpense $cancel): ExpenseResource
    {
        $this->authorize('cancel', $expense);
        $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $cancel($expense, $request->input('reason'), $request->user());

        return ExpenseResource::make($expense->load('vehicle', 'category'));
    }

    public function receipt(Expense $expense): StreamedResponse
    {
        $this->authorize('view', $expense);
        $disk = Storage::disk(config('taxi.files_disk'));
        abort_unless($expense->receipt_path && $disk->exists($expense->receipt_path), 404);

        return $disk->response($expense->receipt_path);
    }

    public function categories(): JsonResponse
    {
        $this->authorize('viewAny', Expense::class);

        return response()->json(['data' => ExpenseCategory::where('is_active', true)->orderBy('group')->orderBy('name')->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'group' => $c->group->value, 'group_label' => $c->group->label()])]);
    }
}
