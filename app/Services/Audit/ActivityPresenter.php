<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\CertificateType;
use App\Models\Department;
use App\Models\Nationality;
use App\Models\Position;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Turns activity_log rows into "field: old -> new" lines a person can read:
 * bookkeeping columns are dropped, foreign keys become names (never internal
 * ids), DATE values lose their midnight timestamp. Used by the profile's
 * History tab and the admin Audit log.
 *
 * @phpstan-type Change array{field: string, old: mixed, new: mixed}
 */
final class ActivityPresenter
{
    /** Columns never shown: bookkeeping, internal ids or secrets. */
    private const array HIDDEN = [
        'id', 'company_id', 'employee_id', 'public_id', 'created_by', 'updated_by', 'photo_file_id', 'file_id',
        'password', 'remember_token', 'doc_number', 'doc_number_hash',
    ];

    /** Foreign key => [model, display column, label]. */
    private const array LOOKUPS = [
        'position_id' => [Position::class, 'title', 'position'],
        'current_project_id' => [Project::class, 'code', 'project'],
        'project_id' => [Project::class, 'code', 'project'],
        'department_id' => [Department::class, 'name', 'department'],
        'nationality_id' => [Nationality::class, 'name', 'nationality'],
        'role_id' => [Role::class, 'name', 'role'],
        'user_id' => [User::class, 'name', 'user'],
        'certificate_type_id' => [CertificateType::class, 'name', 'certificate type'],
    ];

    /**
     * Names for every foreign key in these activities, in one query per key.
     *
     * @param  iterable<Activity>  $activities
     * @return array<string, array<int, string>>
     */
    public function names(iterable $activities): array
    {
        $ids = [];
        foreach ($activities as $activity) {
            foreach ($this->values($activity) as $values) { // new, then old
                foreach ($values as $key => $value) {
                    if (isset(self::LOOKUPS[$key]) && is_numeric($value)) {
                        $ids[$key][] = (int) $value;
                    }
                }
            }
        }

        $names = [];
        foreach ($ids as $key => $values) {
            [$model, $column] = self::LOOKUPS[$key];
            /** @var array<int, string> $map */
            $map = $model::query()->withoutGlobalScopes()->whereIn('id', array_unique($values))->pluck($column, 'id')->all();
            $names[$key] = $map;
        }

        return $names;
    }

    /**
     * @param  array<string, array<int, string>>  $names  from names()
     * @param  bool  $hideValues  list the changed fields only (medical records)
     * @return list<Change>
     */
    public function changes(Activity $activity, array $names, bool $hideValues = false): array
    {
        [$new, $old] = $this->values($activity);

        $fields = [];
        foreach (array_unique([...array_keys($new), ...array_keys($old)]) as $key) {
            if (in_array($key, self::HIDDEN, true)) {
                continue;
            }
            // A new record: listing every empty field as "- -> -" is noise.
            if ($activity->event === 'created' && ($new[$key] ?? null) === null) {
                continue;
            }
            $fields[] = [
                'field' => self::LOOKUPS[$key][2] ?? $key,
                'old' => $hideValues ? null : $this->display($key, $old[$key] ?? null, $names),
                'new' => $hideValues ? null : $this->display($key, $new[$key] ?? null, $names),
            ];
        }

        return $fields;
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} new and old values */
    private function values(Activity $activity): array
    {
        /** @var Collection<string, mixed>|null $raw */
        $raw = $activity->attribute_changes;
        $new = $raw?->get('attributes');
        $old = $raw?->get('old');

        return [is_array($new) ? $new : [], is_array($old) ? $old : []];
    }

    /** @param array<string, array<int, string>> $names */
    private function display(string $key, mixed $value, array $names): mixed
    {
        // DATE columns are logged as midnight-UTC timestamps; show the calendar date.
        if (is_string($value) && preg_match('/^(\d{4}-\d{2}-\d{2})T00:00:00(\.0+)?Z$/', $value, $m) === 1) {
            return $m[1];
        }
        if ($value === null || ! isset(self::LOOKUPS[$key])) {
            return $value;
        }

        return $names[$key][(int) $value] ?? '(removed)';
    }
}
