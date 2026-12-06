<?php

use App\Modules\Core\Actions\ResetOperationalData;
use App\Modules\Core\Support\Files;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
use App\Modules\Maintenance\Services\ReminderService;
use App\Modules\Tracking\Services\Tracking;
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
    $this->info('Conservés : '.Vehicle::count().' taxi(s), '.Driver::count().' chauffeur(s), '.User::count().' compte(s), affectations en cours, paramètres.');

    if (! $this->option('force') && ! $this->confirm('Confirmer l\'effacement définitif ?')) {
        $this->info('Annulé : rien n\'a été effacé.');

        return 1;
    }

    $counts = $reset();
    $this->table(['Données', 'Lignes effacées'], collect($counts)->map(fn ($n, $k) => [$k, $n])->values()->all());
    if ($counts['justificatifs'] === -1) {
        $this->warn('Les données sont effacées, mais les fichiers justificatifs n\'ont pas pu être supprimés du stockage (voir les journaux).');
    }
    $this->info('Terminé. Vous pouvez saisir les données réelles.');

    return 0;
})->purpose('Efface toute l\'activité en conservant taxis et chauffeurs');

// Diagnostic du stockage des fichiers (justificatifs, photos) : écrit, relit et supprime un fichier test.
// N'affiche aucune clé secrète.
Artisan::command('taxi:check-storage', function () {
    $name = Files::diskName();
    $config = config("filesystems.disks.{$name}", []);
    $cloud = array_keys(Files::cloudDisks(env('LARAVEL_CLOUD_DISK_CONFIG')));
    $this->line('TAXI_FILES_DISK : '.(env('TAXI_FILES_DISK') ?: 'non défini').' · FILESYSTEM_DISK : '.(env('FILESYSTEM_DISK') ?: 'non défini')
        .' · buckets Laravel Cloud : '.($cloud ? implode(', ', $cloud) : 'aucun'));
    $this->info("Disque : {$name} · pilote : ".($config['driver'] ?? 'non défini'));
    if (($config['driver'] ?? null) === 's3') {
        $this->line('Bucket : '.(empty($config['bucket']) ? 'MANQUANT' : 'défini').' · région : '.($config['region'] ?? 'MANQUANTE')
            .' · endpoint : '.(parse_url($config['endpoint'] ?? '', PHP_URL_HOST) ?: 'par défaut (AWS)')
            .' · clés : '.(empty($config['key']) || empty($config['secret']) ? 'MANQUANTES' : 'définies'));
    }
    $path = 'diagnostic/test-'.now()->format('YmdHis').'.txt';
    try {
        $disk = Files::disk();
        $disk->put($path, 'TAXI MANAGER');
        $ok = $disk->get($path) === 'TAXI MANAGER';
        $disk->delete($path);
        $ok ? $this->info('Stockage OK : écriture, lecture et suppression réussies.') : $this->error('Lecture incorrecte du fichier test.');

        return $ok ? 0 : 1;
    } catch (Throwable $e) {
        $this->error('Échec : '.class_basename($e).' — '.mb_substr($e->getMessage(), 0, 500));

        return 1;
    }
})->purpose('Vérifie le stockage des fichiers (justificatifs, photos)');

// Suivi de position : effacement des positions de plus de 90 jours, chaque nuit.
Artisan::command('taxi:purge-locations', function () {
    $this->info(Tracking::purge().' position(s) effacée(s).');
})->purpose('Efface les positions des chauffeurs de plus de 90 jours');

Schedule::command('taxi:purge-locations')->dailyAt('03:00')->timezone('Africa/Brazzaville');
