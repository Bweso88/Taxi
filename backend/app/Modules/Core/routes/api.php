<?php

use App\Modules\Core\Http\Controllers\SettingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('settings', [SettingController::class, 'show']);
    Route::patch('settings', [SettingController::class, 'update']);
    Route::get('audit-logs', [SettingController::class, 'audit']);
});
