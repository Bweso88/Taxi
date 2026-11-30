<?php

use App\Modules\Maintenance\Services\ReminderService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rappels d'assurance et de vidange (notifications), chaque matin à 7 h (heure de Brazzaville).
Artisan::command('taxi:reminders', function (ReminderService $reminders) {
    $this->info($reminders->run().' rappel(s) créé(s).');
})->purpose('Crée les notifications de rappel (assurances, vidanges)');

Schedule::command('taxi:reminders')->dailyAt('07:00')->timezone('Africa/Brazzaville');
