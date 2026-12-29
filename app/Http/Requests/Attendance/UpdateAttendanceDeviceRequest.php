<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** PATCH admin/attendance/devices/{device} (route group: can:attendance.devices.edit). */
final class UpdateAttendanceDeviceRequest extends FormRequest
{
    /** @var list<int> */
    private array $projectIds = [];

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'counted' => ['required', 'boolean'],
            'projects' => ['present', 'array', 'max:20'],
            'projects.*' => ['string', 'ulid', 'distinct'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            /** @var User $user */
            $user = $this->user();
            /** @var list<string> $wanted */
            $wanted = $this->input('projects', []);
            $this->projectIds = array_values(Project::query()->where('company_id', $user->company_id)
                ->whereIn('public_id', $wanted)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
            if (count($this->projectIds) !== count($wanted)) {
                $validator->errors()->add('projects', 'One of the projects no longer exists. Reload the page and choose again.');
            }
        }];
    }

    /** @return list<int> */
    public function projectIds(): array
    {
        return $this->projectIds;
    }
}
