<?php

use App\Modules\Fleet\Http\Controllers\AssignmentController;
use App\Modules\Fleet\Http\Controllers\DriverController;
use App\Modules\Fleet\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::get('vehicles/{vehicle}/photo', [VehicleController::class, 'photo'])->name('vehicles.photo')->middleware('signed');

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('vehicles', [VehicleController::class, 'index']);
    Route::post('vehicles', [VehicleController::class, 'store']);
    Route::get('vehicles/{vehicle}', [VehicleController::class, 'show']);
    // POST accepté pour l'envoi multipart (photo).
    Route::post('vehicles/{vehicle}', [VehicleController::class, 'update']);
    Route::patch('vehicles/{vehicle}', [VehicleController::class, 'update']);
    Route::delete('vehicles/{vehicle}', [VehicleController::class, 'destroy']);
    Route::post('vehicles/{vehicle}/status', [VehicleController::class, 'changeStatus']);
    Route::get('vehicles/{vehicle}/financials', [VehicleController::class, 'financials']);
    Route::get('vehicles/{vehicle}/history', [VehicleController::class, 'history']);
    Route::post('vehicles/{vehicle}/assignments', [AssignmentController::class, 'store']);
    Route::post('assignments/{assignment}/end', [AssignmentController::class, 'end']);

    Route::get('drivers', [DriverController::class, 'index']);
    Route::post('drivers', [DriverController::class, 'store']);
    Route::get('drivers/{driver}', [DriverController::class, 'show']);
    Route::patch('drivers/{driver}', [DriverController::class, 'update']);
    Route::get('drivers/{driver}/financials', [DriverController::class, 'financials']);
    Route::get('drivers/{driver}/assignments', [DriverController::class, 'assignments']);
});
