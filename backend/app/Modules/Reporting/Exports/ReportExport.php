<?php

namespace App\Modules\Reporting\Exports;

use App\Modules\Reporting\Services\ReportTable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Export Excel d'un rapport : montants en nombres (calculables dans Excel). */
class ReportExport implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    public function __construct(private ReportTable $table) {}

    public function array(): array
    {
        $keys = array_keys($this->table->columns);
        $rows = array_map(fn ($row) => array_map(fn ($k) => $row[$k] ?? null, $keys), $this->table->rows);
        if ($this->table->totals) {
            $rows[] = array_map(fn ($k) => $this->table->totals[$k] ?? null, $keys);
        }

        return [[$this->table->title.' — '.$this->table->subtitle], [], ...[array_column($this->table->columns, 'label')], ...$rows];
    }

    public function headings(): array
    {
        return ['TAXI MANAGER'];
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true, 'size' => 14]], 4 => ['font' => ['bold' => true]]];
    }

    public function title(): string
    {
        return mb_substr($this->table->title, 0, 31);
    }
}
