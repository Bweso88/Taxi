<?php

use App\Modules\Payroll\Http\Controllers\PayrollController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('payrolls', [PayrollController::class, 'index']);
    Route::get('payrolls/preview', [PayrollController::class, 'preview']);
    Route::get('payrolls/history', [PayrollController::class, 'history']);
    Route::post('payrolls', [PayrollController::class, 'validatePayroll']);
    Route::post('payrolls/{payroll}/payments', [PayrollController::class, 'pay']);
    Route::get('payments', [PayrollController::class, 'payments']);
    Route::post('payments/{payment}/cancel', [PayrollController::class, 'cancelPayment']);
    Route::get('payments/{payment}/receipt-link', [PayrollController::class, 'receiptLink']);
    Route::get('closures', [PayrollController::class, 'closures']);
    Route::post('closures', [PayrollController::class, 'close']);
});

// Lien signé à durée limitée (ouvert dans le navigateur du téléphone).
Route::get('payments/{payment}/receipt', [PayrollController::class, 'receipt'])->name('payments.receipt')->middleware('signed');
