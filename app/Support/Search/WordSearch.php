<?php

namespace App\Support\Search;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * How the search boxes match what was typed: a field starts with it or, for codes and names,
 * every word typed starts a word in it. Both can use an index, which matching text anywhere cannot.
 */
class WordSearch
{
    /**
     * The LIKE pattern for a field that starts with what was typed.
     */
    public function startingWith(string $typed): string
    {
        return addcslashes(trim($typed), '\\%_').'%';
    }

    /**
     * Every word typed, as letters and digits.
     *
     * @return list<string>
     */
    public function allWords(string $typed): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', $typed, -1, PREG_SPLIT_NO_EMPTY);
    }

    /**
     * The words to look up in the database's word index. It leaves out short words,
     * so they are dropped when a longer word is there to search by.
     *
     * @return list<string>
     */
    public function words(string $typed): array
    {
        $words = $this->allWords($typed);
        $long = array_values(array_filter($words, fn (string $word) => mb_strlen($word) >= (int) config('warepro.search.min_word_length')));

        return $long === [] ? $words : $long;
    }

    /**
     * Keep the records in which every word typed starts a word of the given fields, so "helmet"
     * finds "Sample cycling helmet" and "eye" finds "SMP-EYE-01".
     * MariaDB and MySQL answer this from the full-text index on those fields. Other databases
     * have none, so they compare the text itself, taking a space or a hyphen as the start of a word.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  non-empty-list<string>  $columns  the fields of one full-text index, in its order
     * @param  list<string>  $words  from words()
     * @return Builder<TModel>
     */
    public function whereWordsStart(Builder $query, array $columns, array $words): Builder
    {
        if ($words !== [] && in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $query->whereFullText($columns, collect($words)->map(fn (string $word) => "+{$word}*")->implode(' '), ['mode' => 'boolean']);
        }

        return $this->whereWordsStartInText($query, $columns, $words);
    }

    /**
     * The same match without a word index, by comparing the text itself: a space or a hyphen
     * starts a word. For fields with no full-text index, where the records read are already few.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  non-empty-list<string>  $columns
     * @param  list<string>  $words  from allWords()
     * @return Builder<TModel>
     */
    public function whereWordsStartInText(Builder $query, array $columns, array $words): Builder
    {
        if ($words === []) {
            return $query->whereRaw('1 = 0');
        }

        foreach ($words as $word) {
            $query->where(function (Builder $query) use ($columns, $word) {
                foreach ($columns as $column) {
                    $query->orWhereLike($column, "{$word}%")->orWhereLike($column, "% {$word}%")->orWhereLike($column, "%-{$word}%");
                }
            });
        }

        return $query;
    }
}
