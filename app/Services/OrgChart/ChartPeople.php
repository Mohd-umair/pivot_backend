<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Scopes\ProjectScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which employees belong on an organisation chart: staff, foremen and charge
 * hands, but no labour. An admin can overrule this per designation
 * (positions.show_on_chart).
 */
final class ChartPeople
{
    /** Titles shown whatever the contract says: charge hands are on labour contracts. */
    public const array TITLES = ['foreman', 'charge hand', 'chargehand'];

    /** @return Builder<Employee> the people of the project who belong on its chart */
    public function of(Project $project): Builder
    {
        return $this->chartable($this->working($project->company_id)->where('current_project_id', $project->id));
    }

    /** @return Builder<Employee> everybody who has not left, whatever project they are on */
    public function working(int $companyId): Builder
    {
        // The permission on the chart decides here, not the list of employees.
        return Employee::query()->withoutGlobalScope(ProjectScope::class)
            ->where('company_id', $companyId)->where('status', '!=', EmployeeStatus::Left);
    }

    /**
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    public function chartable(Builder $query): Builder
    {
        return $query->where(static fn (Builder $q) => $q
            ->whereHas('position', static fn (Builder $p) => $p->where('show_on_chart', true))
            ->orWhere(static fn (Builder $auto) => $auto
                ->whereDoesntHave('position', static fn (Builder $p) => $p->whereNotNull('show_on_chart'))
                ->where(static fn (Builder $any) => $any
                    ->where('contract_type', ContractType::Staff)
                    ->orWhereHas('position', static fn (Builder $p) => $p->where(static function (Builder $titles): void {
                        foreach (self::TITLES as $title) {
                            $titles->orWhere('title', 'like', "%{$title}%");
                        }
                    })))));
    }
}
