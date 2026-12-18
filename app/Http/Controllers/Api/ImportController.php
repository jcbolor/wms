<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Exports\ArrayExport;
use App\Support\Imports\ImportDefinition;
use App\Support\Imports\LocationImport;
use App\Support\Imports\OpeningBalanceImport;
use App\Support\Imports\SheetReader;
use App\Support\Imports\SkuImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Spreadsheet imports: download a template, upload to check every row, then upload again to save.
 * Nothing is saved unless every row passes.
 */
class ImportController extends Controller
{
    /**
     * @var array<string, class-string<ImportDefinition>>
     */
    public const TYPES = [
        'skus' => SkuImport::class,
        'locations' => LocationImport::class,
        'opening_balances' => OpeningBalanceImport::class,
    ];

    private const MAX_ROWS = 5000;

    public function template(string $type): BinaryFileResponse
    {
        return Excel::download(new ArrayExport($this->definition($type)->headings()), "warepro-{$type}-template.xlsx");
    }

    public function store(Request $request, string $type): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv', 'max:10240'],
            'commit' => ['boolean'],
        ]);

        $definition = $this->definition($type);
        $rows = array_values(array_map(
            fn (array $row) => array_map(fn ($value) => is_string($value) ? trim($value) : $value, $row),
            Excel::toArray(new SheetReader, $request->file('file'))[0] ?? [],
        ));

        if ($rows === [] || count($rows) > self::MAX_ROWS) {
            return response()->json(['message' => $rows === [] ? 'The file has no rows.' : 'Split the file: at most '.self::MAX_ROWS.' rows per import.'], 422);
        }

        $errors = [];
        foreach ($rows as $index => $row) {
            $validator = Validator::make($row, $definition->rules());
            $validator->after(fn ($validator) => $definition->check($validator, $row, $rows));

            if ($validator->fails()) {
                // +2: spreadsheet rows count from 1 and the first row holds the headings.
                $errors[] = ['row' => $index + 2, 'messages' => $validator->errors()->all()];
            }
        }

        $committed = false;
        if ($errors === [] && $request->boolean('commit')) {
            DB::transaction(fn () => $definition->import($rows));
            $committed = true;
        }

        return response()->json(['data' => [
            'rows' => count($rows),
            'valid' => count($rows) - count($errors),
            'errors' => $errors,
            'committed' => $committed,
            'preview' => array_slice($rows, 0, 10),
        ]]);
    }

    private function definition(string $type): ImportDefinition
    {
        abort_unless(array_key_exists($type, self::TYPES), 404);

        return app(self::TYPES[$type]);
    }
}
