<?php

use App\Modules\Tracking\Http\Controllers\DriverTrackingController;
use App\Modules\Tracking\Http\Controllers\TrackingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('me/tracking', [DriverTrackingController::class, 'status']);
    Route::post('me/tracking/consent', [DriverTrackingController::class, 'consent']);
    Route::post('me/shifts/start', [DriverTrackingController::class, 'start']);
    Route::post('me/shifts/end', [DriverTrackingController::class, 'end']);
    Route::post('me/locations', [DriverTrackingController::class, 'locations']);

    Route::get('tracking/live', [TrackingController::class, 'live']);
    Route::get('tracking/drivers/{driver}/trail', [TrackingController::class, 'trail']);
});
