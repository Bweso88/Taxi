<?php

use App\Modules\Revenue\Http\Controllers\RevenueController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('revenues', [RevenueController::class, 'index']);
    Route::post('revenues', [RevenueController::class, 'store']);
    Route::get('revenues/{revenue}', [RevenueController::class, 'show']);
    Route::patch('revenues/{revenue}', [RevenueController::class, 'update']);
    Route::post('revenues/{revenue}/validate', [RevenueController::class, 'validateRevenue']);
    Route::post('revenues/{revenue}/remit', [RevenueController::class, 'remit']);
    Route::post('revenues/{revenue}/cancel', [RevenueController::class, 'cancel']);
});
