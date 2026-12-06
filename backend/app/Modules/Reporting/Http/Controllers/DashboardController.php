<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Http\Requests\PeriodRequest;
use App\Modules\Reporting\Services\DashboardService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __invoke(PeriodRequest $request, DashboardService $dashboard): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403);

        return response()->json(['data' => $dashboard->build($request->period(), $request->filters(), $request->user())]);
    }
}
