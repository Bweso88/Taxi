<?php

namespace App\Modules\Core\Actions;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Support\Files;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Remise à zéro avant la saisie des données réelles.
 *
 * Conservé : taxis, chauffeurs, affectations en cours, TOUS les comptes de connexion (personnel et
 * chauffeurs), paramètres, catégories de dépenses, téléphones enregistrés pour le push.
 * Effacé : toute l'activité (recettes, dépenses, avances, paies, paiements, clôtures, maintenance,
 * assurances, immobilisations, dettes de l'entreprise, notifications, journal d'audit) et les
 * justificatifs.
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

            return $counts;
        });

        // Justificatifs des dépenses effacées (les photos des taxis sont conservées). Un problème de
        // stockage est signalé sans annuler la remise à zéro, déjà enregistrée en base.
        try {
            $disk = Files::disk();
            $counts['justificatifs'] = count($disk->allFiles('receipts'));
            $disk->deleteDirectory('receipts');
        } catch (Throwable $e) {
            $counts['justificatifs'] = -1;
            Log::warning('Remise à zéro : justificatifs non supprimés', ['error' => $e->getMessage()]);
        }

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
