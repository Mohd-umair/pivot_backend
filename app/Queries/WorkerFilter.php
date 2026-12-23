<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Employee;
use App\Models\Position;
use Illuminate\Database\Eloquent\Builder;

/**
 * The worker filters shared by the induction register and the medical
 * worklist: employee number and name (both "contains") and positions.
 * They only narrow a query that is already limited to the user's projects.
 */
final readonly class WorkerFilter
{
    /** @param  list<string>  $positions  public ids */
    public function __construct(
        public ?string $employeeNo = null,
        public ?string $name = null,
        public array $positions = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->employeeNo === null && $this->name === null && $this->positions === [];
    }

    /** @param  Builder<Employee>  $query */
    public function apply(Builder $query): void
    {
        if ($this->employeeNo !== null) {
            $query->where('employee_no', 'like', self::contains($this->employeeNo));
        }
        if ($this->name !== null) {
            $query->where('full_name', 'like', self::contains($this->name));
        }
        if ($this->positions !== []) {
            $query->whereIn('position_id', Position::query()->whereIn('public_id', $this->positions)->select('id'));
        }
    }

    /** LIKE pattern with the user's wildcards escaped. */
    private static function contains(string $term): string
    {
        return '%'.addcslashes($term, '\\%_').'%';
    }
}
