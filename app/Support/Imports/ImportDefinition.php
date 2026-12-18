<?php

namespace App\Support\Imports;

use Illuminate\Validation\Validator;

/**
 * One kind of spreadsheet import: its columns, how each row is checked, and how it is saved.
 */
interface ImportDefinition
{
    /**
     * Column headings, as they appear in the template.
     *
     * @return list<string>
     */
    public function headings(): array;

    /**
     * Validation rules for one row, keyed by snake_case heading.
     *
     * @return array<string, mixed>
     */
    public function rules(): array;

    /**
     * Checks that need the database or other rows (unknown codes, duplicates in the file).
     *
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $rows
     */
    public function check(Validator $validator, array $row, array $rows): void;

    /**
     * Save every row. Runs inside one transaction, only when every row passed.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function import(array $rows): void;
}
