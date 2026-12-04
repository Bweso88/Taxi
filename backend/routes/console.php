<?php

use App\Modules\Core\Actions\ResetOperationalData;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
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

// Remise à zéro avant la saisie des données réelles : conserve taxis et chauffeurs.
Artisan::command('taxi:reset-data {--force : Ne pas demander de confirmation}', function (ResetOperationalData $reset) {
    $this->warn('Cette commande EFFACE toute l\'activité : recettes, dépenses, avances, paies, paiements, clôtures,');
    $this->warn('maintenance, assurances, dettes de l\'entreprise, notifications et justificatifs.');
    $this->info('Conservés : '.Vehicle::count().' taxi(s), '.Driver::count().' chauffeur(s), affectations en cours, comptes, paramètres.');

    if (! $this->option('force') && ! $this->confirm('Confirmer l\'effacement définitif ?')) {
        $this->info('Annulé : rien n\'a été effacé.');

        return 1;
    }

    $counts = $reset();
    $this->table(['Données', 'Lignes effacées'], collect($counts)->map(fn ($n, $k) => [$k, $n])->values()->all());
    if ($counts['comptes de démonstration'] === 0 && User::where('email', 'like', '%'.ResetOperationalData::DEMO_EMAIL_DOMAIN)->where('role', '!=', 'driver')->exists()) {
        $this->warn('Comptes de démonstration conservés : aucun autre propriétaire actif. Créez votre compte (TAXI_ADMIN_EMAIL) puis relancez.');
    }
    $this->info('Terminé. Vous pouvez saisir les données réelles.');

    return 0;
})->purpose('Efface toute l\'activité en conservant taxis et chauffeurs');
