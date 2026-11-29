<?php

use App\Modules\DriverAccount\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('driver-transactions', [TransactionController::class, 'index']);
    Route::get('driver-debts', [TransactionController::class, 'debts']);
    Route::post('driver-transactions', [TransactionController::class, 'store']);
    Route::post('driver-transactions/{transaction}/approve', [TransactionController::class, 'approve']);
    Route::post('driver-transactions/{transaction}/reject', [TransactionController::class, 'reject']);
    Route::post('driver-transactions/{transaction}/cancel', [TransactionController::class, 'cancel']);
});
