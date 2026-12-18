<?php

namespace App\Support\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * A plain sheet: a bold heading row and the given rows, for templates and report exports.
 */
class ArrayExport implements FromArray, WithColumnWidths, WithHeadings, WithStyles
{
    /**
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows
     */
    public function __construct(private array $headings, private array $rows = []) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    /**
     * Column widths from the headings and the first rows. Measuring every cell (auto-size)
     * doubles the time a large export takes.
     *
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        $sample = array_slice($this->rows, 0, 500);
        $widths = [];
        foreach ($this->headings as $index => $heading) {
            $longest = max(mb_strlen((string) $heading), ...array_map(fn ($row) => mb_strlen((string) ($row[$index] ?? '')), $sample ?: [[]]));
            $widths[Coordinate::stringFromColumnIndex($index + 1)] = min(60, $longest + 2);
        }

        return $widths;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
