<?php

use App\Modules\Core\Http\Controllers\DeviceController;
use App\Modules\Core\Http\Controllers\NotificationController;
use App\Modules\Core\Http\Controllers\SettingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('settings', [SettingController::class, 'show']);
    Route::patch('settings', [SettingController::class, 'update']);
    Route::get('audit-logs', [SettingController::class, 'audit']);
    Route::get('notifications', [NotificationController::class, 'index']);
    Route::get('notifications/unread', [NotificationController::class, 'unread']);
    Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('devices', [DeviceController::class, 'store']);
    Route::delete('devices', [DeviceController::class, 'destroy']);
});
