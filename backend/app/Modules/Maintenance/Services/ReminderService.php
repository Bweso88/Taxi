<?php

namespace App\Modules\Maintenance\Services;

use App\Modules\Core\Models\AppNotification;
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
 *
 * Exécuté chaque jour par le planificateur (taxi:reminders) et à chaque consultation des notifications.
 */
class ReminderService
{
    public const INSURANCE_THRESHOLDS = [14, 7];

    public function __construct(private OilChangeSchedule $oil) {}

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

        return $created;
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

        return $notification->wasRecentlyCreated ? 1 : 0;
    }
}
