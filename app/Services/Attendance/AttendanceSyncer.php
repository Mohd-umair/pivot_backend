<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Contracts\Attendance\PunchSource;
use App\Models\AttendanceDevice;
use App\Models\AttendanceSync;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Copies recent punches into attendance_days, one row per employee, device and
 * day. Each day is replaced as a whole, so running it again is safe. Employee
 * numbers the app does not know are counted and skipped.
 *
 * @phpstan-type Counts array{days: int, devices: int, new_devices: int, people: int, unknown_people: int}
 */
final readonly class AttendanceSyncer
{
    public function __construct(private PunchSource $source) {}

    /** @return Counts */
    public function sync(int $companyId): array
    {
        $today = CarbonImmutable::parse($this->source->today());
        $oldest = $today->subDays((int) config('attendance.keep_days') - 1);
        $from = $this->from($companyId, $today, $oldest);

        [$deviceIds, $new] = $this->saveDevices($companyId, $from->toDateString());

        /** @var array<string, int> $employees */
        $employees = Employee::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('company_id', $companyId)->pluck('id', 'employee_no')
            ->mapWithKeys(static fn (int $id, int|string $no): array => ['#'.mb_strtoupper(trim((string) $no)) => $id])
            ->all();

        $known = $unknown = [];
        $days = 0;
        for ($day = $from; $day <= $today; $day = $day->addDay()) {
            $rows = [];
            foreach ($this->source->day($day->toDateString()) as $p) {
                $employeeId = $employees['#'.$p['employee_no']] ?? null;
                $deviceId = $deviceIds['#'.$p['serial']] ?? null;
                if ($employeeId === null) {
                    $unknown['#'.$p['employee_no']] = true;
                }
                if ($employeeId === null || $deviceId === null) {
                    continue; // a device that appeared a moment ago is there on the next update
                }
                $known[$employeeId] = true;
                $rows["{$employeeId}|{$deviceId}"] = [
                    'employee_id' => $employeeId,
                    'attendance_device_id' => $deviceId,
                    'work_date' => $day->toDateString(),
                    'punches' => $p['punches'],
                    'last_punch_at' => $this->utc($p['last_punch_at']),
                ];
            }

            DB::transaction(static function () use ($companyId, $day, $rows): void {
                DB::table('attendance_days')->where('work_date', $day->toDateString())
                    ->whereIn('attendance_device_id', DB::table('attendance_devices')->select('id')->where('company_id', $companyId))
                    ->delete();
                foreach (array_chunk(array_values($rows), 1000) as $chunk) {
                    DB::table('attendance_days')->insert($chunk);
                }
            });
            $days++;
        }

        DB::table('attendance_days')->where('work_date', '<', $oldest->toDateString())->delete();

        return [
            'days' => $days,
            'devices' => count($deviceIds),
            'new_devices' => $new,
            'people' => count($known),
            'unknown_people' => count($unknown),
        ];
    }

    /** The last days again, and any days missed since the last good update. */
    private function from(int $companyId, CarbonImmutable $today, CarbonImmutable $oldest): CarbonImmutable
    {
        $last = AttendanceSync::query()->where('company_id', $companyId)->where('status', 'completed')->latest('id')->first();
        if ($last?->started_at === null) {
            return $oldest;
        }

        $reread = (int) config('attendance.reread_days') - 1;
        $lastDay = CarbonImmutable::parse($last->started_at->copy()->setTimezone($this->timezone())->toDateString());
        $from = $lastDay->min($today)->subDays($reread);

        return $from->max($oldest);
    }

    /** @return array{array<string, int>, int} "#serial" => id, and how many are new */
    private function saveDevices(int $companyId, string $since): array
    {
        /** @var list<string> $areas */
        $areas = array_map(mb_strtolower(...), (array) config('attendance.worker_areas'));
        $devices = AttendanceDevice::query()->withTrashed()->where('company_id', $companyId)->get()
            ->keyBy(static fn (AttendanceDevice $d): string => '#'.$d->serial);

        $new = 0;
        foreach ($this->source->devices($since) as $d) {
            $device = $devices->get('#'.$d['serial']);
            if ($device === null) {
                $device = new AttendanceDevice([
                    'company_id' => $companyId,
                    'serial' => $d['serial'],
                    'is_counted' => in_array(mb_strtolower((string) $d['area']), $areas, true),
                ]);
                $devices->put('#'.$d['serial'], $device);
                $new++;
            }
            $device->fill([
                'name' => $d['name'] ?? $device->name,
                'area' => $d['area'] ?? $device->area,
                'clock_wrong' => $d['clock_wrong'],
                'last_punch_at' => $d['last_punch_at'] === null ? $device->last_punch_at : $this->utc($d['last_punch_at']),
            ])->save();
        }

        return [$devices->map(static fn (AttendanceDevice $d): int => $d->id)->all(), $new];
    }

    private function utc(string $local): string
    {
        return CarbonImmutable::parse($local, $this->timezone())->utc()->format('Y-m-d H:i:s');
    }

    private function timezone(): string
    {
        return (string) config('induction.timezone');
    }
}
