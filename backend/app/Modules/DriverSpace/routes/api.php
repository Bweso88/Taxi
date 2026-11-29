<?php

use App\Modules\DriverSpace\Http\Controllers\MySpaceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active', 'role:driver'])->prefix('me')->group(function () {
    Route::get('dashboard', [MySpaceController::class, 'dashboard']);
    Route::get('revenues', [MySpaceController::class, 'revenues']);
    Route::post('revenues', [MySpaceController::class, 'declare']);
    Route::get('finances', [MySpaceController::class, 'finances']);
    Route::post('advance-requests', [MySpaceController::class, 'requestAdvance']);
    Route::get('vehicle', [MySpaceController::class, 'vehicle']);
});
