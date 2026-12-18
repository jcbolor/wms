<?php

namespace App\Support\Imports;

use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Reads the first sheet as rows keyed by their snake_case headings.
 */
class SheetReader implements SkipsEmptyRows, ToArray, WithHeadingRow
{
    public function array(array $array): void
    {
        //
    }
}
