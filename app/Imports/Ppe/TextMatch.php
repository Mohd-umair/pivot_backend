<?php

declare(strict_types=1);

namespace App\Imports\Ppe;

/**
 * Loose matching of site spellings to the app's names, for suggestions only:
 * "Coveralls (CIVIL - dark Blue)" finds the item "Coverall" and the colour
 * "Civil dark blue"; "Safety Glass(Clear)" finds "Safety glasses". Words are
 * compared by their first five letters, so plurals and small typos still meet.
 */
final class TextMatch
{
    private const array STOP_WORDS = ['for', 'of', 'the', 'and', 'with', 'a', 'an', 'to', 'in', 'on'];

    /** @return list<string> */
    public static function stems(string $text): array
    {
        $words = preg_split('/[^a-z0-9]+/', strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stems = [];
        foreach ($words as $word) {
            if (! in_array($word, self::STOP_WORDS, true)) {
                $stems[] = substr($word, 0, 5);
            }
        }

        return array_values(array_unique($stems));
    }

    /** Shared words / all words of both (0 to 1). */
    public static function score(string $a, string $b): float
    {
        $x = self::stems($a);
        $y = self::stems($b);
        $all = count(array_unique([...$x, ...$y]));

        return $all === 0 ? 0.0 : count(array_intersect($x, $y)) / $all;
    }

    /**
     * The key of the candidate that matches best, if it is close enough.
     *
     * @template K of array-key
     *
     * @param  array<K, string>  $candidates  key => name
     * @return K|null
     */
    public static function best(string $text, array $candidates, float $minimum = 0.5): int|string|null
    {
        $bestKey = null;
        $bestScore = $minimum - 0.000001; // a score equal to the minimum still counts
        foreach ($candidates as $key => $name) {
            if (mb_strtolower(trim($name)) === mb_strtolower(trim($text))) {
                return $key;
            }
            $score = self::score($text, $name);
            if ($score > $bestScore) {
                $bestKey = $key;
                $bestScore = $score;
            }
        }

        return $bestKey;
    }

    /**
     * "Coveralls (CIVIL - dark Blue)" => ["Coveralls", "CIVIL - dark Blue"].
     *
     * @return array{0: string, 1: string|null}
     */
    public static function splitBrackets(string $text): array
    {
        if (preg_match('/^(.*?)\s*\((.*)\)\s*$/u', trim($text), $m) === 1 && trim($m[1]) !== '') {
            return [trim($m[1]), trim($m[2]) === '' ? null : trim($m[2])];
        }

        return [trim($text), null];
    }
}
