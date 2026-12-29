<?php

declare(strict_types=1);

namespace App\Exports\Support;

use App\Support\Auth\ComplianceVisibility;

/**
 * Takes out of an Excel sheet what the user may not see. A sheet writes all
 * its columns and says which ones belong to inductions, certificates, ID
 * documents and medical data; a group the user sees nowhere is left out, and
 * one they see on some projects is empty on the rows of the others.
 */
final readonly class ComplianceColumns
{
    /** @var list<array{projects: list<int>|null, columns: list<int>}> */
    private array $groups;

    /**
     * All positions count from 0.
     *
     * @param  list<int>  $inductions
     * @param  list<int>  $certificates
     * @param  list<int>  $documents
     * @param  list<int>  $medical
     */
    public function __construct(ComplianceVisibility $visible, array $inductions, array $certificates, array $documents, array $medical = [])
    {
        $this->groups = [
            ['projects' => $visible->inductions, 'columns' => $inductions],
            ['projects' => $visible->certificates, 'columns' => $certificates],
            ['projects' => $visible->documents, 'columns' => $documents],
            ['projects' => $visible->medical, 'columns' => $medical],
        ];
    }

    /**
     * @template T
     *
     * @param  list<T>  $cells
     * @return list<T|null>
     */
    public function row(array $cells, ?int $projectId): array
    {
        foreach ($this->groups as $group) {
            if (ComplianceVisibility::covers($group['projects'], $projectId)) {
                continue;
            }
            foreach ($group['columns'] as $column) {
                $cells[$column] = null;
            }
        }

        return $this->only($cells);
    }

    /**
     * The same columns of a heading, width or total row.
     *
     * @template T
     *
     * @param  array<int, T>  $cells
     * @return list<T>
     */
    public function only(array $cells): array
    {
        foreach ($this->groups as $group) {
            if ($group['projects'] === []) {
                $cells = array_diff_key($cells, array_flip($group['columns']));
            }
        }
        ksort($cells);

        return array_values($cells);
    }

    /**
     * Where the given columns end up (from 1, as SheetLayout counts them).
     *
     * @param  list<int>  $columns
     * @return list<int>
     */
    public function positions(array $columns, int $total): array
    {
        $kept = $this->only(range(0, $total - 1));

        return array_map(
            static fn (int $i): int => $i + 1,
            array_keys(array_intersect($kept, $columns)),
        );
    }
}
