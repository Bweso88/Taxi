<?php

namespace App\Modules\Reporting\Services;

use Carbon\Carbon;

/**
 * Tableau de rapport neutre, rendu en JSON (aperçu mobile), PDF ou Excel.
 * Types de colonnes : text, date, money, number, percent.
 */
final class ReportTable
{
    /**
     * @param  array<string, array{label: string, type: string}>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $totals
     */
    public function __construct(
        public string $title,
        public string $subtitle,
        public array $columns,
        public array $rows,
        public array $totals = [],
    ) {}

    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'columns' => collect($this->columns)->map(fn ($c, $key) => ['key' => $key, ...$c])->values(),
            'rows' => $this->rows,
            'totals' => $this->totals ?: null,
        ];
    }

    public static function formatCell(mixed $value, string $type): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($type) {
            'money' => number_format((int) $value, 0, ',', ' '),
            'number' => number_format((float) $value, 0, ',', ' '),
            'percent' => number_format((float) $value, 1, ',', ' ').' %',
            'date' => Carbon::parse($value)->format('d/m/Y'),
            default => (string) $value,
        };
    }
}
