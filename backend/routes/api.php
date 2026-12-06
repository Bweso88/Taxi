<?php

use Illuminate\Support\Facades\Route;

/*
| API REST v1 de TAXI MANAGER. Chaque module déclare ses routes dans
| app/Modules/<Module>/routes/api.php ; elles sont montées ici sous /api/v1.
*/
Route::prefix('v1')->group(function () {
    foreach (['Identity', 'Core', 'Fleet', 'Revenue', 'Expense', 'DriverAccount', 'Payroll', 'Maintenance', 'Financing', 'Tracking', 'Reporting', 'DriverSpace'] as $module) {
        require app_path("Modules/{$module}/routes/api.php");
    }
});
