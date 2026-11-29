<?php

namespace App\Modules\Fleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fleet\Actions\AssignDriver;
use App\Modules\Fleet\Actions\EndAssignment;
use App\Modules\Fleet\Http\Requests\AssignmentRequest;
use App\Modules\Fleet\Http\Resources\AssignmentResource;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\VehicleAssignment;
use Illuminate\Http\Request;

class AssignmentController extends Controller
{
    public function store(AssignmentRequest $request, Vehicle $vehicle, AssignDriver $assign): AssignmentResource
    {
        $this->authorize('assign', Vehicle::class);
        $assignment = $assign($vehicle, Driver::findOrFail($request->integer('driver_id')), $request->input('starts_on'), $request->user(), $request->input('notes'));

        return AssignmentResource::make($assignment->load('driver', 'vehicle'));
    }

    public function end(Request $request, VehicleAssignment $assignment, EndAssignment $end): AssignmentResource
    {
        $this->authorize('assign', Vehicle::class);
        $request->validate(['ends_on' => ['required', 'date']]);

        return AssignmentResource::make($end($assignment, $request->input('ends_on'))->load('driver', 'vehicle'));
    }
}
