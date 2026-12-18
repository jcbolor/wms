<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCustomer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Gap-free document numbers per customer and type, e.g. RCV-000042.
 */
#[Fillable(['type', 'prefix', 'next_number'])]
class DocumentSequence extends Model
{
    use BelongsToCustomer;

    /**
     * Take the next number for a document type, locking the row so two users never get the same one.
     */
    public static function next(string $type): string
    {
        return DB::transaction(function () use ($type): string {
            $sequence = static::query()->where('type', $type)->lockForUpdate()->first()
                ?? static::create(['type' => $type, 'prefix' => config("warepro.document_prefixes.{$type}", strtoupper($type))]);

            $number = $sequence->next_number ?? 1;
            $sequence->forceFill(['next_number' => $number + 1])->save();

            return sprintf('%s-%06d', $sequence->prefix, $number);
        });
    }
}
