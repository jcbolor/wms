<?php

namespace App\Rules;

use BackedEnum;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * One or more statuses of an enum, separated by commas ("allocated,picking"),
 * so a link can open a list filtered to several stages at once.
 */
class StatusList implements ValidationRule
{
    /**
     * @param  class-string<BackedEnum>  $enum
     */
    public function __construct(private string $enum) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (explode(',', (string) $value) as $status) {
            if ($this->enum::tryFrom(trim($status)) === null) {
                $fail("“{$status}” is not a status this list can be filtered by.");

                return;
            }
        }
    }

    /**
     * @return list<string>
     */
    public static function values(string $value): array
    {
        return array_map('trim', explode(',', $value));
    }
}
