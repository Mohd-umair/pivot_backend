<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Models\Position;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The standard structure of the company: under which designation each one
 * normally works (positions.works_under_id). One list for all projects. The new
 * posts of a chart are placed by it (StaffRequirement).
 */
final class StandardStructure
{
    public const string DRAFT = 'draft';

    public const string MANUAL = 'manual';

    /**
     * The first draft, as words of a title: designation => the one it works under.
     *
     * Every line is read off the sample chart of one project (Organizational
     * Chart-PVT, sheet Chart), except the charge hand under the foreman, which
     * the company decided on 29 Dec 2026. A designation the sample does not
     * have gets no draft. It is a draft: an admin checks each line on Standard structure.
     */
    private const array UNDER = [
        'project director' => null,
        'project manager' => 'project director',
        'secretary' => 'project director',
        'receptionist' => 'project director',
        // The site
        'construction manager' => 'project manager',
        'project engineer' => 'construction manager',
        'site engineer' => 'project engineer',
        'surveyor' => 'project engineer',
        'lifting supervisor' => 'project engineer',
        'foreman' => 'site engineer',
        'charge hand' => 'foreman',
        // Accounts and commercial
        'account manager' => 'project director',
        'accountant' => 'account manager',
        'cashier' => 'accountant',
        'commercial manager' => 'project director',
        'quantity surveyor' => 'commercial manager',
        'estimator' => 'commercial manager',
        'contract manager' => 'commercial manager',
        'contract engineer' => 'contract manager',
        'procurement manager' => 'commercial manager',
        'procurement officer' => 'procurement manager',
        // Project control, planning, documents
        'project control manager' => 'project director',
        'cost control engineer' => 'project control manager',
        'planning engineer' => 'cost control engineer',
        'planning manager' => 'project director',
        'planner' => 'planning manager',
        'document control manager' => 'project director',
        'document controller' => 'document control manager',
        // QA/QC
        'qc manager' => 'project director',
        'qc coordinator' => 'qc manager',
        'qc document controller' => 'qc manager',
        'qc engineer' => 'qc coordinator',
        'qc inspector' => 'qc engineer',
        // Health and safety
        'hse manager' => 'project director',
        'safety manager' => 'hse manager',
        'environmental manager' => 'hse manager',
        'nurse' => 'hse manager',
        'welfare officer' => 'hse manager',
        'hse advisor' => 'safety manager',
        // Admin and logistics
        'admin manager' => 'project director',
        'timekeeper' => 'admin manager',
        'logistic manager' => 'project director',
        'storekeeper' => 'logistic manager',
        // Engineering and BIM
        'engineering manager' => 'project director',
        'engineering coordinator' => 'engineering manager',
        'architect' => 'engineering coordinator',
        'structural engineer' => 'engineering coordinator',
        'draftsman' => 'engineering coordinator',
        'bim manager' => 'project director',
        'bim coordinator' => 'bim manager',
        'bim modeller' => 'bim coordinator',
    ];

    /** Spellings of the same word. */
    private const array SAME = [
        'sr' => 'senior', 'snr' => 'senior', 'jr' => 'junior', 'asst' => 'assistant', 'assitant' => 'assistant',
        'foremen' => 'foreman', 'formen' => 'foreman', 'chargehand' => 'charge hand', 'accounts' => 'account',
        'contracts' => 'contract', 'logistics' => 'logistic', 'supervisior' => 'supervisor', 'modeler' => 'modeller',
    ];

    /** Sr. X stands above X, and X above Asst. X or Jr. X: the sample chart does so everywhere. */
    private const array RANKS = ['senior' => 0, 'assistant' => 2, 'junior' => 2];

    /** @return Collection<int, Position> every designation, by id */
    public function positions(): Collection
    {
        return Position::query()->orderBy('title')->orderBy('id')->get()->toBase()->keyBy('id');
    }

    /**
     * The designations above this one, the nearest first.
     *
     * @param  Collection<int, Position>  $positions  by id
     * @return list<int>
     */
    public function above(Collection $positions, int $id): array
    {
        $found = [];
        $next = $positions->get($id)?->works_under_id;
        while ($next !== null && $next !== $id && ! in_array($next, $found, true) && $positions->has($next)) {
            $found[] = $next;
            $next = $positions->get($next)?->works_under_id;
        }

        return $found;
    }

    /** An admin chooses (or confirms) under which designation this one works; null = under nobody. */
    public function set(Position $position, ?Position $under): void
    {
        if ($under !== null) {
            if ($under->id === $position->id) {
                throw ValidationException::withMessages(['works_under' => 'A designation cannot work under itself.']);
            }
            if (in_array($position->id, $this->above($this->positions(), $under->id), true)) {
                throw ValidationException::withMessages(['works_under' => "{$under->title} is below {$position->title} in the structure already. Choose another designation."]);
            }
        }
        $position->update(['works_under_id' => $under?->id, 'works_under_source' => self::MANUAL]);
    }

    /**
     * Fills in the draft for every designation nobody has decided yet.
     *
     * @param  array<int, int>  $people  how many people have each designation: of two that fit, the bigger one is taken
     * @return int how many designations got a line
     */
    public function draft(array $people): int
    {
        return DB::transaction(function () use ($people): int {
            $positions = $this->positions();
            $read = $positions->map(fn (Position $p): array => $this->read($p->title));
            $filled = 0;
            foreach ($positions as $position) {
                if ($position->works_under_source !== null || $position->works_under_id !== null) {
                    continue;
                }
                $under = $this->suggest($position, $positions, $read, $people);
                // Never a circle with what an admin chose by hand.
                if ($under !== null && ! in_array($position->id, [$under->id, ...$this->above($positions, $under->id)], true)) {
                    $position->update(['works_under_id' => $under->id, 'works_under_source' => self::DRAFT]);
                    $filled++;
                }
            }

            return $filled;
        });
    }

    /**
     * The designations as a tree, top down: each with how deep it stands.
     *
     * @param  Collection<int, Position>  $positions  by id
     * @return array<int, int> id => level (0 = under nobody), in the order of the tree
     */
    public function tree(Collection $positions): array
    {
        $children = [];
        foreach ($positions as $position) {
            $parent = $position->works_under_id !== null && $positions->has($position->works_under_id) ? $position->works_under_id : 0;
            $children[$parent][] = $position->id;
        }
        $levels = [];
        $walk = static function (int $id, int $level) use (&$walk, &$levels, $children): void {
            if (isset($levels[$id])) {
                return;
            }
            $levels[$id] = $level;
            foreach ($children[$id] ?? [] as $child) {
                $walk($child, $level + 1);
            }
        };
        // The designations with others under them come first: the structure, then the rest by name.
        $roots = $children[0] ?? [];
        usort($roots, static fn (int $a, int $b): int => isset($children[$b]) <=> isset($children[$a]));
        foreach ($roots as $root) {
            $walk($root, 0);
        }
        // A circle has no top: it should not exist, but nothing may be lost.
        foreach ($positions->keys() as $id) {
            $levels[$id] ??= 0;
        }

        return $levels;
    }

    /**
     * @param  Collection<int, Position>  $positions
     * @param  Collection<int, array{base: string, rank: int, step: string|null, extra: list<string>}>  $read
     * @param  array<int, int>  $people
     */
    private function suggest(Position $position, Collection $positions, Collection $read, array $people): ?Position
    {
        /** @var array{base: string, rank: int, step: string|null, extra: list<string>} $own */
        $own = $read->get($position->id);
        $best = function (Collection $ids) use ($positions, $read, $people, $own): ?Position {
            $score = static function (int $id) use ($read, $people, $own): array {
                $extra = $read->get($id)['extra'] ?? [];
                $shared = count(array_intersect(array_map(self::stem(...), $own['extra']), array_map(self::stem(...), $extra)));

                // The same trade first (Charge Hand (Mason) under Foreman - Mason), then the plain title, then the one most people have.
                return [$shared, $extra === [] ? 1 : 0, $people[$id] ?? 0];
            };
            $id = $ids->sort(static fn (int $a, int $b): int => $score($b) <=> $score($a))->first();

            return $id === null ? null : $positions->get($id);
        };
        $ids = static fn (callable $fits): Collection => $read->filter($fits)->keys()->reject(static fn (int $id): bool => $id === $position->id)->values();

        // Sr. X above X above Asst. X: the same title, one rank higher.
        for ($rank = $own['rank'] - 1; $rank >= 0; $rank--) {
            $found = $best($ids(static fn (array $r): bool => $r['base'] === $own['base'] && $r['rank'] === $rank));
            if ($found !== null) {
                return $found;
            }
        }

        // Else the designation the sample chart has above it; if the company has none of those, the one above that.
        $step = $own['step'] === null ? null : self::UNDER[$own['step']];
        while ($step !== null) {
            foreach ([1, 0, 2] as $rank) {
                $found = $best($ids(static fn (array $r): bool => $r['step'] === $step && $r['rank'] === $rank));
                if ($found !== null) {
                    return $found;
                }
            }
            $step = self::UNDER[$step];
        }

        return null;
    }

    /**
     * A title in plain words: what it is without Sr. / Asst., its rank, which line of the draft it is, and the words left over (the trade).
     *
     * @return array{base: string, rank: int, step: string|null, extra: list<string>}
     */
    private function read(string $title): array
    {
        $text = (string) preg_replace('~qa\s*/\s*qc|q\s*/\s*c|\bqaqc\b~', ' qc ', mb_strtolower($title));
        $text = str_replace(['time keeper', 'store keeper'], ['timekeeper', 'storekeeper'], (string) preg_replace('/[^a-z0-9]+/', ' ', $text));
        $words = [];
        foreach (explode(' ', trim($text)) as $word) {
            array_push($words, ...explode(' ', self::SAME[$word] ?? $word));
        }
        $rank = 1;
        foreach ($words as $word) {
            $rank = self::RANKS[$word] ?? $rank;
        }
        $base = implode(' ', array_values(array_filter($words, static fn (string $w): bool => $w !== '' && ! isset(self::RANKS[$w]))));

        $step = null;
        foreach (array_keys(self::UNDER) as $phrase) {
            if (str_contains(" {$base} ", " {$phrase} ") && strlen($phrase) > strlen((string) $step)) {
                $step = $phrase; // the longest wins: a quantity surveyor is no surveyor
            }
        }
        $extra = $step === null ? [] : array_values(array_diff(explode(' ', $base), explode(' ', $step)));

        return ['base' => $base, 'rank' => $rank, 'step' => $step, 'extra' => $extra];
    }

    /** Mason and masonry, carpenter and carpentry are the same trade. */
    private static function stem(string $word): string
    {
        return substr($word, 0, 5);
    }
}
