<?php

declare(strict_types=1);

namespace App\Http\Resources\Hse;

use App\Models\Employee;
use App\Models\Project;
use Illuminate\Database\Eloquent\Model;

/** Small {id, ...} shapes shared by the HSE resources (public ids only). */
final class HseRefs
{
    /** @return array{id: string, code: string, name: string}|null */
    public static function project(?Project $project): ?array
    {
        return $project === null ? null : ['id' => $project->public_id, 'code' => $project->code, 'name' => $project->name];
    }

    /** @return array{id: string, employee_no: string, full_name: string}|null */
    public static function employee(?Employee $employee): ?array
    {
        return $employee === null ? null : [
            'id' => $employee->public_id,
            'employee_no' => $employee->employee_no,
            'full_name' => $employee->full_name,
        ];
    }

    /**
     * A lookup row (certificate type, PPE item...) as {id, name}; deleted marks a lookup removed since.
     *
     * @return array{id: string, name: string, deleted: bool}|null
     */
    public static function lookup(?Model $lookup): ?array
    {
        if ($lookup === null) {
            return null;
        }

        return [
            'id' => (string) $lookup->getAttribute('public_id'),
            'name' => (string) $lookup->getAttribute('name'),
            'deleted' => method_exists($lookup, 'trashed') && $lookup->trashed(),
        ];
    }
}
