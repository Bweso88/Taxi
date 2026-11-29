<?php

use App\Modules\Reporting\Http\Controllers\DashboardController;
use App\Modules\Reporting\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('dashboard', DashboardController::class);
    Route::get('reports', [ReportController::class, 'index']);
    Route::get('reports/{type}', [ReportController::class, 'show']);
    Route::get('reports/{type}/link', [ReportController::class, 'link']);
});

Route::get('reports/{type}/download', [ReportController::class, 'download'])->name('reports.download')->middleware('signed');
