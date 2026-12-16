<?php

declare(strict_types=1);

namespace App\Services\Hse;

use App\Contracts\Settings\SettingsRepository;
use App\Events\InductionRecorded;
use App\Models\Employee;
use App\Models\Induction;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Records inductions. next_refresher_due is always computed here
 * (conducted_on + settings.refresher_months), never typed in by a user.
 *
 * @phpstan-type InductionData array{induction_type: string, conducted_on: string, conducted_by?: string|null}
 */
final readonly class InductionService
{
    public function __construct(private SettingsRepository $settings) {}

    /**
     * Month arithmetic without overflow: 31-Aug + 6 months = 28-Feb (29-Feb in
     * a leap year), never 3-Mar.
     */
    public function nextRefresherDue(CarbonImmutable $conductedOn): CarbonImmutable
    {
        $months = max(1, $this->settings->integer('refresher_months', 6));

        return $conductedOn->startOfDay()->addMonthsNoOverflow($months);
    }

    /** @param InductionData $data */
    public function record(Employee $employee, array $data, ?Project $project = null): Induction
    {
        $projectId = $project->id ?? HseProject::of($employee);
        $conductedOn = CarbonImmutable::parse($data['conducted_on']);

        $induction = Induction::query()->create([
            'induction_type' => $data['induction_type'],
            'conducted_on' => $conductedOn->toDateString(),
            'conducted_by' => $data['conducted_by'] ?? null,
            'employee_id' => $employee->id,
            'project_id' => $projectId,
            'next_refresher_due' => $this->nextRefresherDue($conductedOn)->toDateString(),
        ]);

        event(new InductionRecorded($induction));

        return $induction;
    }

    /** @param array<string, mixed> $data validated subset of InductionData */
    public function update(Induction $induction, array $data): Induction
    {
        if (isset($data['conducted_on']) && is_string($data['conducted_on'])) {
            $data['next_refresher_due'] = $this->nextRefresherDue(CarbonImmutable::parse($data['conducted_on']))->toDateString();
        }
        $induction->update($data);

        return $induction;
    }

    public function delete(Induction $induction): void
    {
        $induction->delete();
    }

    /**
     * One induction session attended by many workers of one project: all or nothing.
     *
     * @param  InductionData  $data
     * @param  Collection<int, Employee>  $employees  already checked to be on $project
     */
    public function recordSession(Project $project, array $data, Collection $employees): int
    {
        return DB::transaction(function () use ($project, $data, $employees): int {
            foreach ($employees as $employee) {
                $this->record($employee, $data, $project);
            }

            return $employees->count();
        });
    }
}
