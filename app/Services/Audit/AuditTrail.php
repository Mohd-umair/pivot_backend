<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Enums\SensitiveAction;
use App\Models\Employee;
use App\Models\SensitiveAccessLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * The admin Audit log (admin.audit.view, company-wide): every change from
 * activity_log and every sensitive view / scan / export / download from
 * sensitive_access_logs, newest first, filtered and paged.
 *
 * Changes to medical records list the changed FIELDS only, never values:
 * admin.audit.view lets an administrator see who touched a medical record, not
 * what it says (that stays behind the medical permissions).
 *
 * @phpstan-type ActivityFilters array{log?: string|null, event?: string|null, user?: string|null, from?: string|null, to?: string|null}
 * @phpstan-type AccessFilters array{action?: string|null, user?: string|null, search?: string|null, from?: string|null, to?: string|null}
 */
final readonly class AuditTrail
{
    /** activity_log names whose values are hidden in the audit view. */
    private const array VALUE_HIDDEN_LOGS = ['medical'];

    public function __construct(private ActivityPresenter $presenter) {}

    /**
     * @param  ActivityFilters  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function activity(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = Activity::query()->with('causer')
            ->when($filters['log'] ?? null, fn (Builder $q, string $log) => $q->where('log_name', $log))
            ->when($filters['event'] ?? null, fn (Builder $q, string $event) => $q->where('event', $event))
            ->when($this->userId($filters['user'] ?? null), fn (Builder $q, int $id) => $q
                ->where('causer_type', (new User)->getMorphClass())->where('causer_id', $id))
            ->latest('id');
        $this->dateRange($query, $filters['from'] ?? null, $filters['to'] ?? null);

        /** @var LengthAwarePaginator<int, Activity> $page */
        $page = $query->paginate($perPage);
        $activities = $page->getCollection();
        $names = $this->presenter->names($activities);
        $subjects = $this->subjects($activities);

        return $page->through(fn (Activity $a): array => $this->presentActivity($a, $names, $subjects));
    }

    /**
     * @param  array<string, array<int, string>>  $names
     * @param  array<string, array{type: string, label: string, employee_id: string|null}>  $subjects
     * @return array<string, mixed>
     */
    private function presentActivity(Activity $a, array $names, array $subjects): array
    {
        $hidden = in_array($a->log_name, self::VALUE_HIDDEN_LOGS, true);
        $causer = $a->causer;
        /** @var Collection<string, mixed>|null $properties */
        $properties = $a->properties;

        return [
            'at' => $a->created_at?->toIso8601String(),
            'log' => $a->log_name,
            'event' => $a->event,
            'description' => $a->description,
            'subject' => $subjects[$a->subject_type.'#'.$a->subject_id] ?? ($a->subject_type === null ? null : [
                'type' => $this->typeLabel($a->subject_type), 'label' => '(removed)', 'employee_id' => null,
            ]),
            'by' => $causer instanceof User ? ['id' => $causer->public_id, 'name' => $causer->name] : null,
            'changes' => $this->presenter->changes($a, $names, $hidden),
            'values_hidden' => $hidden,
            'details' => $hidden ? [] : ($properties?->all() ?? []),
        ];
    }

    /**
     * @param  AccessFilters  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function access(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = SensitiveAccessLog::query()
            ->with([
                'user:id,public_id,name',
                // Global scopes off: an auditor needs the name even outside their own projects.
                'employee' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'public_id', 'employee_no', 'full_name']),
            ])
            ->when($filters['action'] ?? null, fn (Builder $q, string $action) => $q->where('action', $action))
            ->when($this->userId($filters['user'] ?? null), fn (Builder $q, int $id) => $q->where('user_id', $id))
            ->when(trim((string) ($filters['search'] ?? '')), function (Builder $q, string $term): void {
                $like = addcslashes($term, '\\%_');
                $q->whereIn('employee_id', Employee::query()->withoutGlobalScopes()
                    ->where(fn (Builder $e) => $e->where('employee_no', 'like', "{$like}%")->orWhere('full_name', 'like', "%{$like}%"))
                    ->select('id'));
            })
            ->latest('id');
        $this->dateRange($query, $filters['from'] ?? null, $filters['to'] ?? null);

        /** @var LengthAwarePaginator<int, SensitiveAccessLog> $page */
        $page = $query->paginate($perPage);

        return $page->through(fn (SensitiveAccessLog $log): array => $this->presentAccess($log));
    }

    /** @return array<string, mixed> */
    private function presentAccess(SensitiveAccessLog $log): array
    {
        return [
            'at' => $log->created_at?->toIso8601String(),
            'action' => $log->action->value,
            'action_label' => self::actionLabel($log->action),
            'user' => $log->user === null ? null : ['id' => $log->user->public_id, 'name' => $log->user->name],
            'employee' => $log->employee === null ? null : [
                'id' => $log->employee->public_id,
                'employee_no' => $log->employee->employee_no,
                'full_name' => $log->employee->full_name,
            ],
            'ip_address' => $log->ip_address,
            'user_agent' => $log->user_agent,
            'context' => $log->context ?? [],
        ];
    }

    public static function actionLabel(SensitiveAction $action): string
    {
        return match ($action) {
            SensitiveAction::ViewSensitive => 'Viewed ID number',
            SensitiveAction::ViewMedical => 'Viewed medical data',
            SensitiveAction::QrScan => 'Scanned helmet QR',
            SensitiveAction::Export => 'Exported data',
            SensitiveAction::DownloadFile => 'Opened a file',
        };
    }

    /**
     * Readable names for the records the activities are about, one query per type.
     *
     * @param  Collection<int, Activity>  $activities
     * @return array<string, array{type: string, label: string, employee_id: string|null}>
     */
    private function subjects(Collection $activities): array
    {
        $models = [];
        foreach ($activities->whereNotNull('subject_type')->groupBy('subject_type') as $type => $rows) {
            if (! is_string($type) || ! is_subclass_of($type, Model::class)) {
                continue;
            }
            $ids = $rows->pluck('subject_id')->filter()->unique()->values()->all();
            // withoutGlobalScopes: deleted records and other projects keep their name in the audit trail.
            foreach ($type::query()->withoutGlobalScopes()->whereIn('id', $ids)->get() as $model) {
                $models[$type.'#'.$model->getKey()] = $model;
            }
        }

        $employeeIds = [];
        foreach ($models as $model) {
            $id = $model instanceof Employee ? $model->id : ($model->getAttributes()['employee_id'] ?? null);
            if (is_numeric($id)) {
                $employeeIds[] = (int) $id;
            }
        }
        $employees = Employee::query()->withoutGlobalScopes()->whereIn('id', array_unique($employeeIds))
            ->get(['id', 'public_id', 'employee_no', 'full_name'])->keyBy('id');

        // Records about a user (role assignments) are labelled with that user's name.
        $userIds = array_filter(array_map(static fn (Model $m): mixed => $m->getAttributes()['user_id'] ?? null, $models), 'is_numeric');
        /** @var array<int, string> $userNames */
        $userNames = User::query()->withTrashed()->whereIn('id', array_unique(array_map('intval', $userIds)))->pluck('name', 'id')->all();

        $out = [];
        foreach ($models as $key => $model) {
            $employeeId = $model instanceof Employee ? $model->id : ($model->getAttributes()['employee_id'] ?? null);
            $employee = is_numeric($employeeId) ? $employees->get((int) $employeeId) : null;
            $own = $this->ownLabel($model);
            $userId = $model->getAttributes()['user_id'] ?? null;
            if ($own === '' && is_numeric($userId)) {
                $own = $userNames[(int) $userId] ?? '';
            }

            $out[$key] = [
                'type' => $this->typeLabel($model::class),
                'label' => $employee === null
                    ? $own
                    : "{$employee->employee_no} · {$employee->full_name}".($model instanceof Employee ? '' : ($own !== '' ? " · {$own}" : '')),
                'employee_id' => $employee?->public_id,
            ];
        }

        return $out;
    }

    private function ownLabel(Model $model): string
    {
        foreach (['name', 'title', 'code', 'event'] as $attribute) {
            $value = $model->getAttributes()[$attribute] ?? null; // raw: never touches casts or missing columns
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function typeLabel(string $class): string
    {
        return Str::headline(class_basename($class));
    }

    private function userId(?string $publicId): ?int
    {
        if ($publicId === null || $publicId === '') {
            return null;
        }

        // An unknown id must match nothing, not everything.
        return User::query()->where('public_id', $publicId)->value('id') ?? -1;
    }

    /**
     * Calendar days in Asia/Dubai, both ends included.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    private function dateRange(Builder $query, ?string $from, ?string $to): void
    {
        $tz = (string) config('induction.timezone');
        $table = $query->getModel()->getTable();

        if ($from !== null && $from !== '') {
            $query->where("{$table}.created_at", '>=', CarbonImmutable::parse($from, $tz)->startOfDay()->utc());
        }
        if ($to !== null && $to !== '') {
            $query->where("{$table}.created_at", '<', CarbonImmutable::parse($to, $tz)->addDay()->startOfDay()->utc());
        }
    }
}
