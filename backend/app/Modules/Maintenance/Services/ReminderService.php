<?php

namespace App\Modules\Maintenance\Services;

use App\Modules\Core\Jobs\SendPushNotification;
use App\Modules\Core\Models\AppNotification;
use App\Modules\Financing\Models\BusinessDebt;
use App\Modules\Financing\Services\DebtSchedule;
use App\Modules\Fleet\Enums\VehicleStatus;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Maintenance\Models\VehicleInsurance;
use Carbon\CarbonImmutable;

/**
 * Crée les notifications de rappel (idempotent : chaque rappel a une clé unique).
 *
 * - Assurance : 14 jours avant la fin, puis 7 jours avant, puis à l'expiration.
 *   Si l'assurance est saisie tard (ex. 5 jours avant la fin), seul le rappel le plus urgent est créé.
 * - Vidange : 7 jours avant l'échéance mensuelle, puis en cas de retard.
 * - Dettes de l'entreprise : 7 jours avant chaque échéance, puis en cas d'impayé.
 *
 * Exécuté chaque jour par le planificateur (taxi:reminders) et à chaque consultation des notifications.
 */
class ReminderService
{
    public const INSURANCE_THRESHOLDS = [14, 7];

    public function __construct(private OilChangeSchedule $oil, private DebtSchedule $debts) {}

    public function run(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();
        $created = 0;

        foreach (Vehicle::where('status', '!=', VehicleStatus::Sold)->get() as $vehicle) {
            $insurance = self::currentInsurance($vehicle);
            if ($insurance) {
                $created += $this->insuranceReminder($vehicle, $insurance, $today);
            }
            $schedule = $this->oil->for($vehicle, $today);
            if ($schedule) {
                $created += $this->oilReminder($vehicle, $schedule);
            }
        }

        foreach (BusinessDebt::active()->get() as $debt) {
            foreach ($this->debts->installments($debt, $today) as $i) {
                $amount = number_format($i['remaining'], 0, ',', ' ').' FCFA';
                $date = CarbonImmutable::parse($i['due_on'])->format('d/m/Y');
                $created += match ($i['status']) {
                    'due_soon' => $this->notifyDebt("debt:{$i['id']}:due", 'debt_installment_due', 'warning',
                        "Échéance · {$debt->creditor} · J-{$i['days_left']}", "{$amount} à rembourser le {$date} ({$debt->purpose}).", $debt, $date),
                    'overdue' => $this->notifyDebt("debt:{$i['id']}:overdue", 'debt_installment_overdue', 'critical',
                        "Échéance impayée · {$debt->creditor}", "{$amount} dus depuis le {$date} ({$debt->purpose}).", $debt, $date),
                    default => 0,
                };
            }
        }

        return $created;
    }

    private function notifyDebt(string $key, string $type, string $severity, string $title, string $body, BusinessDebt $debt, string $date): int
    {
        $n = AppNotification::firstOrCreate(['key' => $key], [
            'type' => $type, 'severity' => $severity, 'title' => $title, 'body' => $body,
            'vehicle_id' => $debt->vehicle_id, 'due_on' => CarbonImmutable::createFromFormat('d/m/Y', $date)->toDateString(),
        ]);

        return $this->created($n);
    }

    /** Nouveau rappel : envoyé aussi en push sur les téléphones (après la réponse HTTP si possible). */
    private function created(AppNotification $notification): int
    {
        if (! $notification->wasRecentlyCreated) {
            return 0;
        }
        app()->runningInConsole()
            ? SendPushNotification::dispatchSync($notification->id)
            : SendPushNotification::dispatchAfterResponse($notification->id);

        return 1;
    }

    /** Assurance la plus récente du véhicule (fin la plus tardive). */
    public static function currentInsurance(Vehicle $vehicle): ?VehicleInsurance
    {
        return VehicleInsurance::where('vehicle_id', $vehicle->id)->orderByDesc('ends_on')->orderByDesc('id')->first();
    }

    private function insuranceReminder(Vehicle $vehicle, VehicleInsurance $insurance, CarbonImmutable $today): int
    {
        $days = (int) $today->diffInDays($insurance->ends_on, false);
        $end = $insurance->ends_on->format('d/m/Y');

        if ($days < 0) {
            return $this->notify("insurance:{$insurance->id}:expired", 'insurance_expired', 'critical',
                "Assurance expirée · {$vehicle->plate_number}", "{$insurance->insurer} : expirée depuis le {$end}. Le taxi ne doit pas rouler.", $vehicle, $insurance->ends_on);
        }

        $threshold = collect(self::INSURANCE_THRESHOLDS)->sort()->first(fn ($t) => $days <= $t);
        if ($threshold === null) {
            return 0;
        }

        return $this->notify("insurance:{$insurance->id}:{$threshold}", 'insurance_expiry', $threshold <= 7 ? 'critical' : 'warning',
            "Assurance · {$vehicle->plate_number} · J-{$days}", "{$insurance->insurer} : fin le {$end}. Pensez au renouvellement.", $vehicle, $insurance->ends_on);
    }

    private function oilReminder(Vehicle $vehicle, array $schedule): int
    {
        $date = CarbonImmutable::parse($schedule['due_on']);
        $label = $date->format('d/m/Y');

        return match ($schedule['status']) {
            'due_soon' => $this->notify("oil:{$vehicle->id}:{$schedule['due_on']}:due", 'oil_change_due', 'warning',
                "Vidange · {$vehicle->plate_number} · J-{$schedule['days_left']}", "Vidange mensuelle prévue le {$label}.", $vehicle, $date),
            'overdue' => $this->notify("oil:{$vehicle->id}:{$schedule['due_on']}:overdue", 'oil_change_overdue', 'critical',
                "Vidange en retard · {$vehicle->plate_number}", "La vidange du {$label} n'a pas été enregistrée.", $vehicle, $date),
            default => 0,
        };
    }

    private function notify(string $key, string $type, string $severity, string $title, string $body, Vehicle $vehicle, $dueOn): int
    {
        $notification = AppNotification::firstOrCreate(['key' => $key], [
            'type' => $type, 'severity' => $severity, 'title' => $title, 'body' => $body,
            'vehicle_id' => $vehicle->id, 'due_on' => $dueOn,
        ]);

        return $this->created($notification);
    }
}
