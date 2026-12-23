<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Models\AttendanceDevice;
use App\Models\Project;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Which project(s) each punch device stands on, and whether its punches count. */
final class AttendanceDeviceService
{
    /** @return Collection<int, AttendanceDevice> */
    public function all(int $companyId): Collection
    {
        return AttendanceDevice::query()->where('company_id', $companyId)
            ->with('projects')->orderBy('name')->orderBy('serial')->get();
    }

    /** @return Collection<int, Project> */
    public function projects(int $companyId): Collection
    {
        return Project::query()->where('company_id', $companyId)->orderBy('code')->get();
    }

    /** @param list<int> $projectIds */
    public function update(AttendanceDevice $device, array $projectIds, bool $counted): AttendanceDevice
    {
        return DB::transaction(static function () use ($device, $projectIds, $counted): AttendanceDevice {
            $device->projects()->sync($projectIds);
            $device->forceFill(['is_counted' => $counted, 'checked_name' => $device->name])->save();

            return $device->load('projects');
        });
    }

    /** Sets the suggested project(s) on every counted device that has none. Returns how many were set. */
    public function applySuggestions(int $companyId): int
    {
        $suggester = new DeviceProjectSuggester($this->projects($companyId));

        return DB::transaction(function () use ($companyId, $suggester): int {
            $set = 0;
            foreach ($this->all($companyId) as $device) {
                $ids = $device->is_counted && $device->projects->isEmpty() ? $suggester->suggest($device->name) : [];
                if ($ids !== []) {
                    $this->update($device, $ids, true);
                    $set++;
                }
            }

            return $set;
        });
    }
}
