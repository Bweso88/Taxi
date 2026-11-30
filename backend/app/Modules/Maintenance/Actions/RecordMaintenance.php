<?php

namespace App\Modules\Maintenance\Actions;

use App\Modules\Core\Support\PeriodLock;
use App\Modules\Expense\Actions\RecordExpense;
use App\Modules\Expense\Models\ExpenseCategory;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
use App\Modules\Maintenance\Enums\MaintenanceSystem;
use App\Modules\Maintenance\Enums\MaintenanceType;
use App\Modules\Maintenance\Models\MaintenanceRecord;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre une intervention technique. Son coût éventuel devient UNE dépense liée
 * (catégorie adaptée), pour ne jamais le compter deux fois.
 */
class RecordMaintenance
{
    public function __construct(private RecordExpense $recordExpense) {}

    public function __invoke(Vehicle $vehicle, array $data, User $by): MaintenanceRecord
    {
        PeriodLock::assertOpen($data['performed_on'], field: 'performed_on');
        $type = MaintenanceType::from($data['type']);
        $system = isset($data['system']) ? MaintenanceSystem::from($data['system']) : $type->defaultSystem();
        $part = isset($data['part_name']) ? trim($data['part_name']) : null;

        return DB::transaction(function () use ($vehicle, $data, $by, $type, $system, $part) {
            $expenseId = null;
            if (! empty($data['cost'])) {
                [$group, $name] = $type->expenseCategory($system);
                $category = ExpenseCategory::firstOrCreate(['group' => $group, 'name' => $name]);
                $expenseId = ($this->recordExpense)([
                    'date' => $data['performed_on'],
                    'vehicle_id' => $vehicle->id,
                    'expense_category_id' => $data['expense_category_id'] ?? $category->id,
                    'label' => $type->label().' — '.($part ? "{$part} · " : '').$data['description'],
                    'amount' => (int) $data['cost'],
                    'supplier' => $data['garage'] ?? null,
                ], $by)->id;
            }

            $record = MaintenanceRecord::create([
                'vehicle_id' => $vehicle->id,
                'type' => $type,
                'system' => $system,
                'part_name' => $part ?: null,
                'quantity' => $data['quantity'] ?? 1,
                'performed_on' => $data['performed_on'],
                'mileage' => $data['mileage'] ?? null,
                'description' => $data['description'],
                'garage' => $data['garage'] ?? null,
                'expense_id' => $expenseId,
                'next_due_on' => $data['next_due_on'] ?? null,
                'next_due_mileage' => $data['next_due_mileage'] ?? null,
                'recorded_by' => $by->id,
            ]);

            if (($data['mileage'] ?? 0) > $vehicle->mileage) {
                $vehicle->update(['mileage' => $data['mileage']]);
            }

            return $record;
        });
    }
}
