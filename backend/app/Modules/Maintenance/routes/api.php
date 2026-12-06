<?php

use App\Modules\Maintenance\Http\Controllers\MaintenanceController;
use App\Modules\Maintenance\Http\Controllers\ScheduleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('maintenance', [MaintenanceController::class, 'index']);
    Route::get('maintenance/types', [MaintenanceController::class, 'types']);
    Route::get('maintenance/summary', [MaintenanceController::class, 'summary']);
    Route::post('vehicles/{vehicle}/maintenance', [MaintenanceController::class, 'store']);
    Route::get('alerts', [MaintenanceController::class, 'alerts']);
    Route::post('alerts/dismiss', [MaintenanceController::class, 'dismissAlerts']);
    Route::post('alerts/restore', [MaintenanceController::class, 'restoreAlerts']);

    Route::get('oil-changes', [ScheduleController::class, 'oilChanges']);
    Route::patch('vehicles/{vehicle}/oil-schedule', [ScheduleController::class, 'setOilDay']);
    Route::get('insurances', [ScheduleController::class, 'insurances']);
    Route::get('vehicles/{vehicle}/insurances', [ScheduleController::class, 'vehicleInsurances']);
    Route::post('vehicles/{vehicle}/insurances', [ScheduleController::class, 'storeInsurance']);
});
