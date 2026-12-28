<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Contracts\Attendance\PunchSource;
use App\Models\AttendanceDevice;
use App\Models\AttendanceSync;
use App\Models\Employee;
use App\Models\SupplierWorker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Copies recent punches: every punch into attendance_punches, and one row per
 * employee, device and day into attendance_days (numbers the app does not know
 * are counted and skipped there). Each day is replaced as a whole, so running
 * it again is safe. Then the working days are worked out (WorkDayBuilder).
 *
 * @phpstan-type Counts array{days: int, devices: int, new_devices: int, people: int, unknown_people: int, work_days: int}
 */
final readonly class AttendanceSyncer
{
    public function __construct(private PunchSource $source, private WorkDayBuilder $workDays) {}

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

        /** @var array<string, int> $suppliers */
        $suppliers = SupplierWorker::query()->where('company_id', $companyId)->pluck('id', 'punch_no')
            ->mapWithKeys(static fn (int $id, int|string $no): array => ['#'.$no => $id])->all();

        $known = $unknown = [];
        $days = 0;
        for ($day = $from; $day <= $today; $day = $day->addDay()) {
            $rows = [];
            foreach ($this->source->day($day->toDateString()) as $p) {
                $employeeId = $employees['#'.$p['employee_no']] ?? null;
                $deviceId = $deviceIds['#'.$p['serial']] ?? null;
                if ($employeeId === null && ! isset($suppliers['#'.$p['employee_no']])) {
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

            $punches = $this->punches($companyId, $day, $deviceIds);

            DB::transaction(function () use ($companyId, $day, $rows, $punches): void {
                DB::table('attendance_days')->where('work_date', $day->toDateString())
                    ->whereIn('attendance_device_id', DB::table('attendance_devices')->select('id')->where('company_id', $companyId))
                    ->delete();
                foreach (array_chunk(array_values($rows), 1000) as $chunk) {
                    DB::table('attendance_days')->insert($chunk);
                }

                DB::table('attendance_punches')->where('company_id', $companyId)
                    ->where('punched_at', '>=', $this->utc($day->toDateString()))
                    ->where('punched_at', '<', $this->utc($day->addDay()->toDateString()))
                    ->delete();
                foreach (array_chunk($punches, 1000) as $chunk) {
                    DB::table('attendance_punches')->insert($chunk);
                }
            });
            $days++;
        }

        DB::table('attendance_days')->where('work_date', '<', $oldest->toDateString())->delete();
        DB::table('attendance_punches')->where('company_id', $companyId)->where('punched_at', '<', $this->utc($oldest->toDateString()))->delete();

        // One day earlier too: a night shift of that day ends with the first punches read.
        $this->workDays->build($companyId, $from->subDay()->max($oldest), $today);

        return [
            'days' => $days,
            'devices' => count($deviceIds),
            'new_devices' => $new,
            'people' => count($known),
            'unknown_people' => count($unknown),
            'work_days' => DB::table('attendance_work_days')->where('company_id', $companyId)->where('work_date', $today->toDateString())->count(),
        ];
    }

    /** The last days again, and any days missed since the last good update. */
    private function from(int $companyId, CarbonImmutable $today, CarbonImmutable $oldest): CarbonImmutable
    {
        $last = AttendanceSync::query()->where('company_id', $companyId)->where('status', 'completed')->latest('id')->first();
        if ($last?->started_at === null || ! isset($last->counts['work_days'])) { // never, or not since working days exist
            return $oldest;
        }

        $reread = (int) config('attendance.reread_days') - 1;
        $lastDay = CarbonImmutable::parse($last->started_at->copy()->setTimezone($this->timezone())->toDateString());
        $from = $lastDay->min($today)->subDays($reread);

        return $from->max($oldest);
    }

    /**
     * @param  array<string, int>  $deviceIds
     * @return list<array{company_id: int, punch_no: string, punched_at: string, attendance_device_id: int}>
     */
    private function punches(int $companyId, CarbonImmutable $day, array $deviceIds): array
    {
        $rows = [];
        foreach ($this->source->punches($day->toDateString()) as $p) {
            $deviceId = $deviceIds['#'.$p['serial']] ?? null;
            if ($deviceId !== null) {
                $rows[] = [
                    'company_id' => $companyId,
                    'punch_no' => $p['employee_no'],
                    'punched_at' => $this->utc($p['at']),
                    'attendance_device_id' => $deviceId,
                ];
            }
        }

        return $rows;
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
