<?php

use App\Modules\Expense\Http\Controllers\ExpenseController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('expense-categories', [ExpenseController::class, 'categories']);
    Route::get('expenses', [ExpenseController::class, 'index']);
    Route::post('expenses', [ExpenseController::class, 'store']);
    Route::get('expenses/{expense}', [ExpenseController::class, 'show']);
    Route::post('expenses/{expense}/approve', [ExpenseController::class, 'approve']);
    Route::post('expenses/{expense}/cancel', [ExpenseController::class, 'cancel']);
    Route::get('expenses/{expense}/receipt', [ExpenseController::class, 'receipt']);
});
