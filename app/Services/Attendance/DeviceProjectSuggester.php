<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\Project;

/**
 * Reads the project number out of a device name: "P-165 - Face L1" is P165,
 * "P-167 to P-170" is P167, P168, P169 and P170. A name without a letter after
 * the number also fits P172A, P172B... when there is no plain P172. It only
 * suggests; an admin confirms.
 */
final class DeviceProjectSuggester
{
    private const string NUMBER = '([A-Z]{1,2})\s*-?\s*0*(\d{2,4})\s*([A-Z](?![A-Z]))?';

    /** @var array<string, list<int>> "P|165|A" => project ids */
    private array $exact = [];

    /** @var array<string, list<int>> "P|165" => ids of projects with any letter */
    private array $family = [];

    /** @param iterable<Project> $projects */
    public function __construct(iterable $projects)
    {
        foreach ($projects as $project) {
            // The code says it best; the name only when the code has no project number.
            $code = mb_strtoupper(trim($project->code));
            $found = self::numbers(preg_match('/^\d{2,4}[A-Z]?$/', $code) === 1 ? 'P'.$code : $code);
            foreach ($found === [] ? self::numbers(mb_strtoupper($project->name)) : $found as [$prefix, $number, $letter]) {
                $this->exact["{$prefix}|{$number}|{$letter}"][] = $project->id;
                $this->family["{$prefix}|{$number}"][] = $project->id;
            }
        }
    }

    /** @return list<int> project ids */
    public function suggest(?string $deviceName): array
    {
        if ($deviceName === null) {
            return [];
        }

        $ids = [];
        foreach (self::numbers(mb_strtoupper($deviceName)) as [$prefix, $number, $letter]) {
            $match = $this->exact["{$prefix}|{$number}|{$letter}"]
                ?? ($letter === '' ? $this->family["{$prefix}|{$number}"] ?? [] : []);
            array_push($ids, ...$match);
        }

        return array_values(array_unique($ids));
    }

    /** @return list<array{string, int, string}> prefix, number, letter */
    private static function numbers(string $text): array
    {
        $out = [];
        $range = '/\b'.self::NUMBER.'\s*(?:TO|-|–)\s*([A-Z]{1,2})\s*-?\s*0*(\d{2,4})\b/u';
        if (preg_match($range, $text, $m) === 1 && $m[1] === $m[4] && (int) $m[5] > (int) $m[2] && (int) $m[5] - (int) $m[2] <= 20) {
            foreach (range((int) $m[2], (int) $m[5]) as $n) {
                $out[] = [$m[1], $n, ''];
            }

            return $out;
        }

        preg_match_all('/\b'.self::NUMBER.'\b/u', $text, $all, PREG_SET_ORDER);
        foreach ($all as $m) {
            $out[] = [$m[1], (int) $m[2], $m[3] ?? ''];
        }

        return $out;
    }
}
