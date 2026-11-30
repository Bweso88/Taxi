<?php

use App\Modules\Maintenance\Http\Controllers\MaintenanceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('maintenance', [MaintenanceController::class, 'index']);
    Route::get('maintenance/types', [MaintenanceController::class, 'types']);
    Route::get('maintenance/summary', [MaintenanceController::class, 'summary']);
    Route::post('vehicles/{vehicle}/maintenance', [MaintenanceController::class, 'store']);
    Route::get('alerts', [MaintenanceController::class, 'alerts']);
});
