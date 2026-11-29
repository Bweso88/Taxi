<?php

namespace App\Modules\Core\Http\Requests;

use App\Modules\Core\Support\Period;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filtre de période commun : `period=AAAA-MM` ou `from` / `to` (dates). Par défaut : mois en cours.
 */
class PeriodRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'period' => ['nullable', 'date_format:Y-m'],
            'from' => ['nullable', 'date', 'required_with:to'],
            'to' => ['nullable', 'date', 'after_or_equal:from', 'required_with:from'],
            // « none » accepté pour les dépenses générales (sans véhicule).
            'vehicle_id' => ['nullable'],
            'driver_id' => ['nullable', 'integer'],
        ];
    }

    /** @return array{0: string, 1: string} */
    public function range(): array
    {
        if ($this->filled('from')) {
            return [$this->date('from')->toDateString(), $this->date('to')->toDateString()];
        }
        $period = $this->period();

        return [$period->startDate(), $period->endDate()];
    }

    public function period(): Period
    {
        return $this->filled('period') ? Period::fromString($this->input('period')) : Period::current();
    }

    public function filters(): array
    {
        return array_filter(['vehicle_id' => $this->integer('vehicle_id') ?: null, 'driver_id' => $this->integer('driver_id') ?: null]);
    }
}
