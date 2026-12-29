<?php

declare(strict_types=1);

namespace App\Services\Employees;

use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\EmployeeEmergencyContact;
use App\Models\EmployeeIdentityDocument;
use App\Models\User;
use App\Services\Audit\ActivityPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\Activitylog\Models\Activity;

/**
 * The profile's History tab: activity_log entries for the employee and its HR
 * sub-records, presented without internal ids (foreign keys become names).
 * Encrypted values never reach activity_log in the first place (AuditsChanges).
 */
final readonly class EmployeeHistory
{
    private const array SUBJECTS = [
        Employee::class => 'employee',
        EmployeeIdentityDocument::class => 'identity_document',
        EmployeeEmergencyContact::class => 'emergency_contact',
        EmployeeAssignment::class => 'assignment',
    ];

    public function __construct(private ActivityPresenter $presenter) {}

    /**
     * Changes to documents, contacts and transfers only for a user who may see them.
     *
     * @param  list<string>  $permissions  what the user holds for this employee
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(Employee $employee, array $permissions, int $perPage = 25): LengthAwarePaginator
    {
        $children = [
            'employees.documents.view' => [new EmployeeIdentityDocument, EmployeeIdentityDocument::query()->withTrashed()->where('employee_id', $employee->id)->select('id')],
            'employees.contacts.view' => [new EmployeeEmergencyContact, EmployeeEmergencyContact::query()->withTrashed()->where('employee_id', $employee->id)->select('id')],
            'employees.transfers.view' => [new EmployeeAssignment, EmployeeAssignment::query()->where('employee_id', $employee->id)->select('id')],
        ];

        $children = array_intersect_key($children, array_flip($permissions));

        $query = Activity::query()->with('causer')->where(function (Builder $q) use ($employee, $children): void {
            $q->where(fn (Builder $s) => $s->where('subject_type', $employee->getMorphClass())->where('subject_id', $employee->id));
            foreach ($children as [$model, $ids]) {
                $q->orWhere(fn (Builder $s) => $s->where('subject_type', $model->getMorphClass())->whereIn('subject_id', $ids));
            }
        })->latest('id');

        /** @var LengthAwarePaginator<int, Activity> $page */
        $page = $query->paginate($perPage);
        $names = $this->presenter->names($page->getCollection());

        return $page->through(fn (Activity $activity): array => $this->present($activity, $names));
    }

    /**
     * @param  array<string, array<int, string>>  $names
     * @return array<string, mixed>
     */
    private function present(Activity $activity, array $names): array
    {
        $causer = $activity->causer;

        return [
            'id' => $activity->id,
            'at' => $activity->created_at?->toIso8601String(),
            'event' => $activity->event,
            'subject' => self::SUBJECTS[$activity->subject_type] ?? 'record',
            'by' => $causer instanceof User ? $causer->name : null,
            'changes' => $this->presenter->changes($activity, $names),
        ];
    }
}
