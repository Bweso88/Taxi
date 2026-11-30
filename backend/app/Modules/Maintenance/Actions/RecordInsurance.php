<?php

namespace App\Modules\Maintenance\Actions;

use App\Modules\Expense\Actions\RecordExpense;
use App\Modules\Expense\Enums\ExpenseGroup;
use App\Modules\Expense\Models\ExpenseCategory;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
use App\Modules\Maintenance\Models\VehicleInsurance;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre une assurance (souscription ou renouvellement). La prime, si elle est renseignée,
 * devient une dépense « Assurance » du véhicule, comptée une seule fois.
 */
class RecordInsurance
{
    public function __construct(private RecordExpense $recordExpense) {}

    public function __invoke(Vehicle $vehicle, array $data, User $by): VehicleInsurance
    {
        return DB::transaction(function () use ($vehicle, $data, $by) {
            $expenseId = null;
            if (! empty($data['amount'])) {
                $category = ExpenseCategory::firstOrCreate(['group' => ExpenseGroup::Administrative, 'name' => 'Assurance']);
                $paidOn = min($data['starts_on'], now()->toDateString());
                $expenseId = ($this->recordExpense)([
                    'date' => $paidOn,
                    'vehicle_id' => $vehicle->id,
                    'expense_category_id' => $category->id,
                    'label' => 'Assurance '.$data['insurer'].' — du '.date('d/m/Y', strtotime($data['starts_on'])).' au '.date('d/m/Y', strtotime($data['ends_on'])),
                    'amount' => (int) $data['amount'],
                    'supplier' => $data['insurer'],
                ], $by)->id;
            }

            return VehicleInsurance::create([...$data, 'vehicle_id' => $vehicle->id, 'expense_id' => $expenseId, 'recorded_by' => $by->id]);
        });
    }
}
