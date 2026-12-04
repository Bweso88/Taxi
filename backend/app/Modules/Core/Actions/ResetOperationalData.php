<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Remise à zéro avant la saisie des données réelles.
 *
 * Conservé : taxis, chauffeurs (et leur compte de connexion), affectations en cours, comptes du
 * personnel, paramètres, catégories de dépenses, téléphones enregistrés pour le push.
 * Effacé : toute l'activité (recettes, dépenses, avances, paies, paiements, clôtures, maintenance,
 * assurances, immobilisations, dettes de l'entreprise, notifications, journal d'audit), les
 * justificatifs, et les comptes du personnel de démonstration (@taxi-manager.test) s'il reste un
 * autre propriétaire actif.
 */
class ResetOperationalData
{
    /** Ordre imposé par les clés étrangères (les tables qui référencent d'abord). */
    public const TABLES = [
        'app_notification_reads',
        'app_notifications',
        'debt_payments',
        'debt_installments',
        'business_debts',
        'driver_payments',
        'driver_transactions',
        'driver_payrolls',
        'daily_revenues',
        'vehicle_insurances',
        'maintenance_records',
        'expenses',
        'monthly_closures',
        'vehicle_downtimes',
        'audit_logs',
    ];

    public const DEMO_EMAIL_DOMAIN = '@taxi-manager.test';

    /** @return array<string, int> nombre de lignes effacées par table */
    public function __invoke(): array
    {
        $counts = DB::transaction(function () {
            $counts = [];
            foreach (self::TABLES as $table) {
                $counts[$table] = DB::table($table)->delete();
            }
            // Historique des affectations terminées ; les affectations en cours sont conservées.
            $counts['vehicle_assignments (terminées)'] = DB::table('vehicle_assignments')->whereNotNull('ends_on')->delete();

            // Comptes du personnel de démonstration (mot de passe public) : supprimés seulement s'il
            // reste un autre propriétaire actif, pour ne jamais bloquer l'accès à l'application.
            $demoStaff = User::where('email', 'like', '%'.self::DEMO_EMAIL_DOMAIN)->where('role', '!=', Role::Driver->value);
            $otherAdmin = User::where('role', Role::Admin->value)->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('email')->orWhere('email', 'not like', '%'.self::DEMO_EMAIL_DOMAIN))->exists();
            $counts['comptes de démonstration'] = 0;
            if ($otherAdmin) {
                $ids = $demoStaff->pluck('id');
                DB::table('personal_access_tokens')->where('tokenable_type', (new User)->getMorphClass())->whereIn('tokenable_id', $ids)->delete();
                $counts['comptes de démonstration'] = User::whereIn('id', $ids)->delete();
            }

            return $counts;
        });

        // Justificatifs des dépenses effacées (les photos des taxis sont conservées).
        $disk = Storage::disk(config('taxi.files_disk'));
        $counts['justificatifs'] = count($disk->allFiles('receipts'));
        $disk->deleteDirectory('receipts');

        AuditLog::create([
            'action' => 'reset',
            'auditable_type' => 'database',
            'auditable_id' => 0,
            'reason' => 'Remise à zéro avant la saisie des données réelles (taxis et chauffeurs conservés)',
            'new_values' => $counts,
        ]);

        return $counts;
    }
}
