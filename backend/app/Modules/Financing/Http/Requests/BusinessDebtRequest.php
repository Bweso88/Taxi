<?php

namespace App\Modules\Financing\Http\Requests;

use App\Modules\Financing\Models\BusinessDebt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BusinessDebtRequest extends FormRequest
{
    /** Vérifié avant la validation : un lecteur reçoit un refus (403), pas des erreurs de champs. */
    public function authorize(): bool
    {
        return $this->user()?->can('manage', BusinessDebt::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'creditor' => ['required', 'string', 'max:120'],
            'creditor_phone' => ['nullable', 'string', 'max:30'],
            'purpose' => ['required', 'string', 'max:255'],
            'vehicle_id' => ['nullable', Rule::exists('vehicles', 'id')->whereNull('deleted_at')],
            'principal' => ['required', 'integer', 'min:1', 'max:10000000000'],
            'total_to_repay' => ['nullable', 'integer', 'min:1', 'max:10000000000'],
            'started_on' => ['required', 'date', 'before_or_equal:today'],
            'installments_count' => ['required_without:installments', 'integer', 'min:1', 'max:240'],
            'first_due_on' => ['required_without:installments', 'date'],
            'installments' => ['nullable', 'array', 'min:1', 'max:240'],
            'installments.*.due_on' => ['required', 'date'],
            'installments.*.amount' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'creditor' => 'créancier', 'purpose' => 'objet', 'principal' => 'montant emprunté',
            'total_to_repay' => 'total à rembourser', 'started_on' => 'date de l\'emprunt',
            'installments_count' => 'nombre d\'échéances', 'first_due_on' => 'première échéance',
        ];
    }
}
