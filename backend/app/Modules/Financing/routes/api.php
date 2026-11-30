<?php

use App\Modules\Financing\Http\Controllers\BusinessDebtController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('business-debts', [BusinessDebtController::class, 'index']);
    Route::post('business-debts', [BusinessDebtController::class, 'store']);
    Route::get('business-debts/{debt}', [BusinessDebtController::class, 'show']);
    Route::post('business-debts/{debt}/payments', [BusinessDebtController::class, 'pay']);
    Route::post('business-debts/{debt}/cancel', [BusinessDebtController::class, 'cancel']);
    Route::post('business-debt-payments/{payment}/cancel', [BusinessDebtController::class, 'cancelPayment']);
});
