<?php

namespace App\Modules\Fleet\Actions;

use App\Modules\Fleet\Models\VehicleAssignment;
use Illuminate\Validation\ValidationException;

class EndAssignment
{
    public function __invoke(VehicleAssignment $assignment, string $endsOn): VehicleAssignment
    {
        if ($assignment->ends_on !== null) {
            throw ValidationException::withMessages(['ends_on' => 'Cette affectation est déjà terminée.']);
        }
        if ($endsOn < $assignment->starts_on->toDateString()) {
            throw ValidationException::withMessages(['ends_on' => 'La date de fin précède le début de l\'affectation.']);
        }
        $assignment->update(['ends_on' => $endsOn]);

        return $assignment;
    }
}
