<?php

namespace App\Modules\Maintenance\Services;

use App\Modules\Maintenance\Enums\MaintenanceSystem;
use App\Modules\Maintenance\Models\MaintenanceRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Analyse des réparations d'une période : coût par système (mécanique, électrique…), par véhicule,
 * pièces achetées et pièces achetées plusieurs fois pour un même véhicule.
 *
 * Le coût d'une intervention est celui de sa dépense liée (non annulée) : il n'est jamais compté
 * deux fois et reste cohérent avec le total des dépenses.
 */
class MaintenanceSummary
{
    /** Fenêtre de recherche des pièces rachetées (en mois, jusqu'à la fin de la période). */
    public const REPEAT_WINDOW_MONTHS = 12;

    public function for(string $from, string $to, ?int $vehicleId = null): array
    {
        $records = $this->records($from, $to, $vehicleId);
        $total = (int) $records->sum(fn ($r) => $this->cost($r));

        return [
            'from' => $from,
            'to' => $to,
            'count' => $records->count(),
            'total_cost' => $total,
            'by_system' => collect(MaintenanceSystem::cases())->map(fn (MaintenanceSystem $s) => [
                'system' => $s->value,
                'label' => $s->label(),
                'count' => $records->where('system', $s)->count(),
                'cost' => (int) $records->where('system', $s)->sum(fn ($r) => $this->cost($r)),
            ])->filter(fn ($row) => $row['count'] > 0)->values(),
            'by_vehicle' => $records->groupBy('vehicle_id')->map(fn (Collection $group) => [
                'vehicle' => ['id' => $group->first()->vehicle_id, 'plate_number' => $group->first()->vehicle?->plate_number],
                'count' => $group->count(),
                'cost' => (int) $group->sum(fn ($r) => $this->cost($r)),
            ])->sortByDesc('cost')->values(),
            'parts' => $this->parts($records),
            'repeated_parts' => $this->repeatedParts($from, $to, $vehicleId),
            'interventions' => $records->sortByDesc(fn ($r) => $r->performed_on->toDateString().sprintf('%08d', $r->id))
                ->values()->map(fn (MaintenanceRecord $r) => $this->row($r)),
        ];
    }

    /** Lignes détaillées (rapport PDF / Excel). */
    public function rows(string $from, string $to, ?int $vehicleId = null): Collection
    {
        return $this->records($from, $to, $vehicleId)->sortBy(fn ($r) => $r->performed_on->toDateString())->values()
            ->map(fn (MaintenanceRecord $r) => $this->row($r));
    }

    /** Pièces achetées sur la période : quantité, nombre d'achats, coût total et prix moyen. */
    private function parts(Collection $records): Collection
    {
        return $records->filter(fn ($r) => $r->part_name)
            ->groupBy(fn ($r) => self::normalize($r->part_name))
            ->map(function (Collection $group) {
                $quantity = (int) $group->sum('quantity');
                $cost = (int) $group->sum(fn ($r) => $this->cost($r));

                return [
                    'part' => $group->first()->part_name,
                    'purchases' => $group->count(),
                    'quantity' => $quantity,
                    'total_cost' => $cost,
                    'average_unit_price' => $quantity > 0 ? (int) round($cost / $quantity) : null,
                    'vehicles' => $group->map(fn ($r) => $r->vehicle?->plate_number)->unique()->values(),
                ];
            })
            ->sortByDesc('total_cost')->values();
    }

    /**
     * Même pièce achetée au moins deux fois pour un même véhicule sur les 12 derniers mois,
     * dont au moins une fois pendant la période : signal d'usure anormale ou de réparation mal faite.
     */
    private function repeatedParts(string $from, string $to, ?int $vehicleId): Collection
    {
        $windowStart = CarbonImmutable::parse($to)->subMonthsNoOverflow(self::REPEAT_WINDOW_MONTHS)->addDay()->toDateString();

        return $this->records($windowStart, $to, $vehicleId)
            ->filter(fn ($r) => $r->part_name)
            ->groupBy(fn ($r) => $r->vehicle_id.'|'.self::normalize($r->part_name))
            ->filter(fn (Collection $g) => $g->count() >= 2 && $g->contains(fn ($r) => $r->performed_on->toDateString() >= $from))
            ->map(function (Collection $group) {
                $sorted = $group->sortBy(fn ($r) => $r->performed_on->toDateString())->values();

                return [
                    'vehicle' => ['id' => $sorted->first()->vehicle_id, 'plate_number' => $sorted->first()->vehicle?->plate_number],
                    'part' => $sorted->last()->part_name,
                    'system_label' => $sorted->last()->system->label(),
                    'times' => $sorted->count(),
                    'quantity' => (int) $sorted->sum('quantity'),
                    'total_cost' => (int) $sorted->sum(fn ($r) => $this->cost($r)),
                    'dates' => $sorted->map(fn ($r) => $r->performed_on->toDateString())->values(),
                ];
            })
            ->sortByDesc('times')->values();
    }

    private function records(string $from, string $to, ?int $vehicleId): Collection
    {
        return MaintenanceRecord::with('vehicle', 'expense')
            ->whereBetween('performed_on', [$from, $to])
            ->when($vehicleId, fn ($q, $id) => $q->where('vehicle_id', $id))
            ->get();
    }

    private function cost(MaintenanceRecord $r): int
    {
        return $r->expense && ! $r->expense->isCancelled() ? $r->expense->amount : 0;
    }

    private function row(MaintenanceRecord $r): array
    {
        return [
            'id' => $r->id,
            'date' => $r->performed_on->toDateString(),
            'vehicle' => $r->vehicle?->plate_number,
            'vehicle_id' => $r->vehicle_id,
            'type_label' => $r->type->label(),
            'system' => $r->system->value,
            'system_label' => $r->system->label(),
            'description' => $r->description,
            'part' => $r->part_name,
            'quantity' => $r->quantity,
            'cost' => $this->cost($r),
            'garage' => $r->garage,
            'mileage' => $r->mileage,
        ];
    }

    /** « Batterie 70Ah », « batterie  70ah » → même pièce. */
    public static function normalize(string $part): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($part)));
    }
}
