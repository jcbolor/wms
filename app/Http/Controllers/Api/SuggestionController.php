<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Dispatch;
use App\Models\Location;
use App\Models\Product;
use App\Models\ReceiptLine;
use App\Models\Sku;
use App\Models\StockReturnLine;
use App\Support\Search\WordSearch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Values already used in this company's records, so free-text fields can offer them
 * instead of making people retype (and mistype) the same driver, brand or zone.
 */
class SuggestionController extends Controller
{
    /**
     * Which column each suggestible field reads from.
     *
     * @var array<string, array{class-string<Model>, string}>
     */
    private const FIELDS = [
        'driver' => [Dispatch::class, 'driver_name'],
        'vehicle_plate' => [Dispatch::class, 'vehicle_plate'],
        'helper' => [Dispatch::class, 'helper_name'],
        'brand' => [Product::class, 'brand'],
        'category' => [Product::class, 'category'],
        'color' => [Sku::class, 'color'],
        'size' => [Sku::class, 'size'],
        'zone' => [Location::class, 'zone'],
        'return_condition' => [StockReturnLine::class, 'condition_note'],
        'reject_reason' => [ReceiptLine::class, 'reject_reason'],
    ];

    public function __invoke(Request $request, WordSearch $wordSearch, string $field): JsonResponse
    {
        abort_unless(array_key_exists($field, self::FIELDS), 404);

        $term = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '';
        [$model, $column] = self::FIELDS[$field];

        $values = $model::query()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike($column, $wordSearch->startingWith($term))
                ->orWhere(fn ($query) => $wordSearch->whereWordsStartInText($query, [$column], $wordSearch->allWords($term)))))
            ->distinct()
            ->orderBy($column)
            ->limit(20)
            ->pluck($column);

        return response()->json(['data' => $values]);
    }
}
