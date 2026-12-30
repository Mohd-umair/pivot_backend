<?php

declare(strict_types=1);

namespace App\Queries;

use App\Contracts\Auth\PermissionResolver;
use App\Enums\ComplianceStatus;
use App\Enums\HelmetTagStatus;
use App\Models\Employee;
use App\Models\EmployeeCompliance;
use App\Models\HelmetTag;
use App\Models\Position;
use App\Models\Project;
use App\Models\User;
use App\Services\Compliance\ComplianceWindow;
use App\Support\Auth\ComplianceVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Builds the employee list query from validated filters. ProjectScope (on
 * Employee) has already limited rows to the user's projects; filters only
 * narrow further, so a foreign project id simply returns nothing.
 *
 * @phpstan-type Filters array{search?: string|null, project?: list<string>, contract_type?: list<string>, position?: list<string>, status?: list<string>, compliance?: string|null, tag?: string|null, with_tag?: bool|string, sort?: string|null, direction?: string|null}
 */
final readonly class EmployeeListQuery
{
    /** API sort key => column or sub-select. */
    public const array SORTABLE = ['employee_no', 'full_name', 'contract_type', 'status', 'joining_date', 'position', 'project'];

    public function __construct(private ComplianceWindow $window, private PermissionResolver $permissions) {}

    /**
     * @param  Filters  $filters
     * @return Builder<Employee>
     */
    public function build(array $filters): Builder
    {
        $query = Employee::query()->with(['position:id,public_id,title', 'currentProject:id,public_id,code,name,kind,is_head_office', 'compliance']);

        $this->search($query, $filters['search'] ?? null);

        if (($filters['project'] ?? []) !== []) {
            $query->whereIn('current_project_id', Project::query()->whereIn('public_id', $filters['project'])->select('id'));
        }
        if (($filters['position'] ?? []) !== []) {
            $query->whereIn('position_id', Position::query()->whereIn('public_id', $filters['position'])->select('id'));
        }
        if (($filters['contract_type'] ?? []) !== []) {
            $query->whereIn('contract_type', $filters['contract_type']);
        }
        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }
        if (($filters['compliance'] ?? null) !== null) {
            $status = ComplianceStatus::from($filters['compliance']);
            $ids = EmployeeCompliance::query()->withoutGlobalScopes()->select('employee_id');
            $this->window->constrain($ids->getQuery(), 'next_refresher_due', $status);
            $this->limitToVisibleInductions($ids);
            $query->whereIn('employees.id', $ids);
        }

        // Helmet QR page: tag state, and the tag itself on each row.
        if (filter_var($filters['with_tag'] ?? false, FILTER_VALIDATE_BOOL) || ($filters['tag'] ?? null) !== null) {
            $query->with('activeHelmetTag');
        }
        $active = fn (): Builder => HelmetTag::query()->active()->select('employee_id');
        match ($filters['tag'] ?? null) {
            'none' => $query->whereNotIn('employees.id', $active()),
            'unprinted' => $query->whereIn('employees.id', $active()->whereNull('printed_at')),
            'printed' => $query->whereIn('employees.id', $active()->whereNotNull('printed_at')),
            default => null,
        };

        $this->sort($query, $filters['sort'] ?? null, ($filters['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc');

        return $query;
    }

    /**
     * Filtering by induction status tells who has which status, so it finds
     * only workers whose inductions the signed-in user may see (as ProjectScope,
     * a console command sees everyone).
     *
     * @param  Builder<EmployeeCompliance>  $rows
     */
    private function limitToVisibleInductions(Builder $rows): void
    {
        $user = Auth::user();
        $projectIds = $user instanceof User ? ComplianceVisibility::for($this->permissions->for($user))->inductions : null;
        if ($projectIds !== null) {
            $rows->whereIn('current_project_id', $projectIds);
        }
    }

    /**
     * Name (contains), employee number (starts with) or exact helmet tag code,
     * which is what the top bar's global search box offers.
     *
     * @param  Builder<Employee>  $query
     */
    private function search(Builder $query, ?string $term): void
    {
        $term = trim(preg_replace('/\s+/', ' ', (string) $term) ?? '');
        if ($term === '') {
            return;
        }
        $like = addcslashes($term, '\\%_');

        $query->where(function (Builder $q) use ($like, $term): void {
            $q->where('full_name', 'like', "%{$like}%")
                ->orWhere('employee_no', 'like', "{$like}%")
                ->orWhereIn('employees.id', HelmetTag::query()
                    ->where('tag_code', strtolower($term))
                    ->where('status', HelmetTagStatus::Active->value)
                    ->select('employee_id'));
        });
    }

    /**
     * @param  Builder<Employee>  $query
     * @param  'asc'|'desc'  $direction
     */
    private function sort(Builder $query, ?string $sort, string $direction): void
    {
        match ($sort) {
            'position' => $query->orderBy(Position::query()->select('title')->whereColumn('positions.id', 'employees.position_id'), $direction),
            'project' => $query->orderBy(Project::query()->select('code')->whereColumn('projects.id', 'employees.current_project_id'), $direction),
            'full_name', 'contract_type', 'status', 'joining_date', 'employee_no' => $query->orderBy($sort, $direction),
            default => $query->orderByDesc('joining_date'), // no sort picked: latest joiner first, no date last
        };

        $query->orderByDesc('employees.id'); // then newest added; also keeps paging stable
    }
}
