<?php

namespace App\Modules\Maintenance\Services;

use App\Modules\Core\Support\Period;
use App\Modules\Core\Support\PeriodLock;
use App\Modules\DriverAccount\Enums\TransactionStatus;
use App\Modules\DriverAccount\Models\DriverTransaction;
use App\Modules\Expense\Models\Expense;
use App\Modules\Financing\Models\BusinessDebt;
use App\Modules\Financing\Services\DebtSchedule;
use App\Modules\Fleet\Enums\DriverStatus;
use App\Modules\Fleet\Enums\VehicleStatus;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
use App\Modules\Maintenance\Enums\MaintenanceType;
use App\Modules\Maintenance\Models\MaintenanceRecord;
use App\Modules\Payroll\Models\DriverPayroll;
use App\Modules\Revenue\Enums\RevenueStatus;
use App\Modules\Revenue\Models\DailyRevenue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Alertes calculées à partir des données (aucune alerte stockée ne peut devenir obsolète).
 * Sévérité : critical (rouge), warning (orange), info.
 */
class AlertService
{
    public const MAINTENANCE_DAYS_AHEAD = 15;

    public const MAINTENANCE_KM_AHEAD = 1000;

    public const LICENSE_DAYS_AHEAD = 30;

    /** Alertes de l'utilisateur, sans celles qu'il a masquées. */
    public function forUser(User $user): Collection
    {
        $hidden = DB::table('alert_dismissals')->where('user_id', $user->id)->pluck('alert_key')->flip();

        return $this->all()->reject(fn ($a) => $hidden->has($a['key']))->values();
    }

    /** @param list<string> $keys */
    public function dismiss(User $user, array $keys): int
    {
        $rows = collect($keys)->unique()->map(fn ($k) => ['user_id' => $user->id, 'alert_key' => $k, 'dismissed_at' => now()])->all();
        DB::table('alert_dismissals')->insertOrIgnore($rows);

        return count($rows);
    }

    public function restore(User $user): void
    {
        DB::table('alert_dismissals')->where('user_id', $user->id)->delete();
    }

    public function all(): Collection
    {
        return collect()
            ->merge($this->unremittedRevenues())
            ->merge($this->missingDeclarations())
            ->merge($this->pendingDeclarations())
            ->merge($this->pendingRequests())
            ->merge($this->pendingExpenses())
            ->merge($this->payrollsToValidate())
            ->merge($this->immobilizedVehicles())
            ->merge($this->insurances())
            ->merge($this->oilChanges())
            ->merge($this->debtInstallments())
            ->merge($this->maintenanceDue())
            ->merge($this->licenseExpiry())
            ->sortBy(fn ($a) => ['critical' => 0, 'warning' => 1, 'info' => 2][$a['severity']])
            ->values();
    }

    /** Recettes non remises (reste à encaisser) du mois en cours. */
    public function unremittedRevenues(): Collection
    {
        $rows = DailyRevenue::active()->validated()->whereNull('shortfall_transferred_at')
            ->whereColumn('remitted_amount', '<', 'amount')->get();
        if ($rows->isEmpty()) {
            return collect();
        }

        return collect([$this->alert('unremitted', 'critical', "Recettes non remises ({$rows->count()})",
            'Montants encore détenus par les chauffeurs', $rows->sum(fn ($r) => $r->outstanding()))]);
    }

    /** Taxis en activité avec chauffeur, sans recette déclarée hier. */
    /**
     * Taxis en activité sans aucune remise d'enveloppes pour la semaine écoulée (lundi → dimanche).
     * Les recettes sont remises en fin de semaine : on ne contrôle que les semaines terminées.
     */
    public function missingDeclarations(): Collection
    {
        $weekStart = Carbon::today()->startOfWeek()->subWeek()->toDateString();
        $weekEnd = Carbon::today()->startOfWeek()->subDay()->toDateString();
        $vehicles = Vehicle::with('currentAssignment.driver')->where('status', VehicleStatus::Active)
            ->whereHas('currentAssignment', fn ($q) => $q->where('starts_on', '<=', $weekEnd))
            ->whereDoesntHave('revenues', fn ($q) => $q->whereNull('cancelled_at')
                ->where('date', '>=', $weekStart)->whereRaw('COALESCE(period_start, date) <= ?', [$weekEnd]))
            ->get();

        $label = 'du '.Carbon::parse($weekStart)->format('d/m').' au '.Carbon::parse($weekEnd)->format('d/m');

        return $vehicles->map(fn (Vehicle $v) => $this->alert('missing_revenue', 'warning',
            "Enveloppes non remises · {$v->plate_number}",
            "Semaine {$label} ({$v->currentAssignment->driver->fullName()})", vehicleId: $v->id, keyExtra: $weekStart));
    }

    public function pendingDeclarations(): Collection
    {
        $count = DailyRevenue::active()->where('status', RevenueStatus::Declared)->count();

        return $count ? collect([$this->alert('revenues_to_validate', 'info', "Recettes à valider ({$count})", 'Déclarées par les chauffeurs')]) : collect();
    }

    public function pendingRequests(): Collection
    {
        $requests = DriverTransaction::active()->where('status', TransactionStatus::Requested)->get();

        return $requests->isEmpty() ? collect() : collect([$this->alert('advance_requests', 'warning',
            "Demandes d'avance ou de prêt ({$requests->count()})", 'En attente de votre décision', (int) $requests->sum('amount'))]);
    }

    public function pendingExpenses(): Collection
    {
        $count = Expense::active()->whereNull('approved_at')->count();

        return $count ? collect([$this->alert('expenses_to_approve', 'info', "Dépenses à approuver ({$count})", 'Saisies par les gestionnaires')]) : collect();
    }

    /** Mois précédent non clôturé avec des chauffeurs sans rémunération validée. */
    public function payrollsToValidate(): Collection
    {
        $period = Period::current()->previous();
        if (PeriodLock::isClosed($period)) {
            return collect();
        }
        $active = DailyRevenue::active()->validated()->between($period->startDate(), $period->endDate())->distinct()->pluck('driver_id');
        $done = DriverPayroll::where('period', $period->startDate())->pluck('driver_id');
        $missing = $active->diff($done)->count();

        return $missing ? collect([$this->alert('commissions_to_validate', 'warning', 'Commissions à valider',
            "{$missing} chauffeur(s) · {$period->label()}")]) : collect();
    }

    public function immobilizedVehicles(): Collection
    {
        return Vehicle::whereIn('status', [VehicleStatus::Broken, VehicleStatus::Maintenance, VehicleStatus::Immobilized])->get()
            ->map(fn (Vehicle $v) => $this->alert('vehicle_down', 'warning', "{$v->status->label()} · {$v->plate_number}",
                "{$v->brand} {$v->model}", vehicleId: $v->id));
    }

    /** Assurances expirées, expirant sous 14 jours, ou absentes. */
    public function insurances(): Collection
    {
        return Vehicle::where('status', '!=', VehicleStatus::Sold)->orderBy('plate_number')->get()
            ->map(function (Vehicle $v) {
                $insurance = ReminderService::currentInsurance($v);
                if (! $insurance) {
                    return $this->alert('insurance_missing', 'warning', "Assurance non renseignée · {$v->plate_number}", 'Enregistrez l\'assurance du véhicule', vehicleId: $v->id);
                }
                $days = $insurance->daysLeft();
                if ($days < 0) {
                    return $this->alert('insurance_expired', 'critical', "Assurance expirée · {$v->plate_number}", "{$insurance->insurer} · depuis le ".$insurance->ends_on->format('d/m/Y'), vehicleId: $v->id);
                }
                if ($days <= ReminderService::INSURANCE_THRESHOLDS[0]) {
                    return $this->alert('insurance_expiry', $days <= 7 ? 'critical' : 'warning', "Assurance · {$v->plate_number} · J-{$days}", "{$insurance->insurer} · fin le ".$insurance->ends_on->format('d/m/Y'), vehicleId: $v->id);
                }

                return null;
            })
            ->filter()->values();
    }

    /** Échéances des dettes de l'entreprise à payer sous 7 jours ou impayées. */
    public function debtInstallments(): Collection
    {
        $schedule = app(DebtSchedule::class);

        return BusinessDebt::active()->get()->flatMap(fn (BusinessDebt $d) => $schedule->installments($d)
            ->filter(fn ($i) => in_array($i['status'], ['due_soon', 'overdue'], true))
            ->map(fn ($i) => $this->alert(
                $i['status'] === 'overdue' ? 'debt_installment_overdue' : 'debt_installment_due',
                $i['status'] === 'overdue' ? 'critical' : 'warning',
                ($i['status'] === 'overdue' ? 'Échéance impayée · ' : 'Échéance · ').$d->creditor,
                'Le '.\Carbon\Carbon::parse($i['due_on'])->format('d/m/Y').' · '.$d->purpose,
                $i['remaining'],
            )))->values();
    }

    /** Vidanges mensuelles à faire sous 7 jours ou en retard. */
    public function oilChanges(): Collection
    {
        $schedule = app(OilChangeSchedule::class);

        return Vehicle::where('status', '!=', VehicleStatus::Sold)->whereNotNull('oil_change_day')->orderBy('plate_number')->get()
            ->map(function (Vehicle $v) use ($schedule) {
                $s = $schedule->for($v);
                $date = \Carbon\Carbon::parse($s['due_on'])->format('d/m/Y');

                return match ($s['status']) {
                    'overdue' => $this->alert('oil_change_overdue', 'critical', "Vidange en retard · {$v->plate_number}", "Prévue le {$date}", vehicleId: $v->id),
                    'due_soon' => $this->alert('oil_change_due', 'warning', "Vidange · {$v->plate_number} · J-{$s['days_left']}", "Prévue le {$date}", vehicleId: $v->id),
                    default => null,
                };
            })
            ->filter()->values();
    }

    /** Dernière intervention de chaque type et véhicule dont l'échéance approche ou est dépassée. */
    public function maintenanceDue(): Collection
    {
        $limitDate = Carbon::today()->addDays(self::MAINTENANCE_DAYS_AHEAD);

        return MaintenanceRecord::with('vehicle')
            ->where(fn ($q) => $q->whereNotNull('next_due_on')->orWhereNotNull('next_due_mileage'))
            ->orderByDesc('performed_on')->orderByDesc('id')
            ->get()
            ->unique(fn ($r) => $r->vehicle_id.'-'.$r->type->value)
            ->filter(fn ($r) => $r->vehicle && $r->vehicle->status !== VehicleStatus::Sold)
            // Les vidanges des taxis suivis par calendrier mensuel sont signalées par oilChanges().
            ->reject(fn ($r) => $r->type === MaintenanceType::OilChange && $r->vehicle->oil_change_day)
            ->map(function (MaintenanceRecord $r) use ($limitDate) {
                $byDate = $r->next_due_on && $r->next_due_on->lte($limitDate);
                $kmLeft = $r->next_due_mileage !== null ? $r->next_due_mileage - $r->vehicle->mileage : null;
                $byKm = $kmLeft !== null && $kmLeft <= self::MAINTENANCE_KM_AHEAD;
                if (! $byDate && ! $byKm) {
                    return null;
                }
                $overdue = ($r->next_due_on && $r->next_due_on->isPast()) || ($kmLeft !== null && $kmLeft < 0);
                $detail = collect([
                    $r->next_due_on ? 'échéance '.$r->next_due_on->format('d/m/Y') : null,
                    $kmLeft !== null ? ($kmLeft < 0 ? 'dépassée de '.number_format(-$kmLeft, 0, ',', ' ').' km' : 'dans '.number_format($kmLeft, 0, ',', ' ').' km') : null,
                ])->filter()->implode(' · ');

                return $this->alert('maintenance_due', $overdue ? 'critical' : 'warning',
                    "{$r->type->label()} · {$r->vehicle->plate_number}", ucfirst($detail), vehicleId: $r->vehicle_id);
            })
            ->filter()
            ->values();
    }

    public function licenseExpiry(): Collection
    {
        return Driver::where('status', DriverStatus::Active)->whereNotNull('license_expires_on')
            ->whereDate('license_expires_on', '<=', Carbon::today()->addDays(self::LICENSE_DAYS_AHEAD))->get()
            ->map(fn (Driver $d) => $this->alert('license_expiry', $d->license_expires_on->isPast() ? 'critical' : 'warning',
                "Permis · {$d->fullName()}",
                ($d->license_expires_on->isPast() ? 'Expiré le ' : 'Expire le ').$d->license_expires_on->format('d/m/Y'), driverId: $d->id));
    }

    /**
     * Clé stable d'une alerte : elle change quand la situation change (autre date, autre montant),
     * ce qui fait réapparaître une alerte masquée.
     */
    private function alert(string $type, string $severity, string $title, string $detail, ?int $amount = null, ?int $vehicleId = null, ?int $driverId = null, string $keyExtra = ''): array
    {
        $key = sha1(implode('|', [$type, $vehicleId, $driverId, $detail, $amount, $keyExtra]));

        return compact('type', 'severity', 'title', 'detail', 'amount', 'key') + ['vehicle_id' => $vehicleId, 'driver_id' => $driverId];
    }
}
