<?php

namespace App\Modules\Expense\Actions;

use App\Modules\Core\Support\Files;
use App\Modules\Core\Support\PeriodLock;
use App\Modules\Expense\Enums\ExpenseGroup;
use App\Modules\Expense\Models\Expense;
use App\Modules\Expense\Models\ExpenseCategory;
use App\Modules\Identity\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre une dépense. Pour le carburant, le montant peut être calculé à partir des
 * litres et du prix au litre. Une dépense saisie par le propriétaire est approuvée d'office ;
 * celle d'un gestionnaire reste « à valider » (elle est comptée dès sa saisie).
 */
class RecordExpense
{
    public function __invoke(array $data, User $by, ?UploadedFile $receipt = null): Expense
    {
        PeriodLock::assertOpen($data['date']);

        $category = ExpenseCategory::findOrFail($data['expense_category_id']);
        if (! empty($data['liters']) && ! empty($data['unit_price']) && empty($data['amount'])) {
            $data['amount'] = (int) round($data['liters'] * $data['unit_price']);
        }
        if (empty($data['amount'])) {
            throw ValidationException::withMessages(['amount' => 'Indiquez le montant (ou les litres et le prix au litre).']);
        }
        if ($category->group !== ExpenseGroup::Fuel) {
            unset($data['liters'], $data['unit_price']);
        }
        $data['label'] ??= $category->name;

        $expense = new Expense([...$data, 'recorded_by' => $by->id]);
        if ($receipt) {
            $expense->receipt_path = $receipt->store('receipts', Files::diskName());
        }
        if ($by->isAdmin()) {
            $expense->forceFill(['approved_by' => $by->id, 'approved_at' => now()]);
        }
        $expense->save();

        return $expense;
    }
}
