<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\InductionType;
use App\Models\Employee;
use App\Models\Induction;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Induction>
 */
class InductionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'project_id' => Project::factory(),
            'induction_type' => InductionType::Initial,
            'conducted_on' => $on = CarbonImmutable::instance(fake()->dateTimeBetween('-8 months', 'now'))->startOfDay(),
            'conducted_by' => fake()->name(),
            'next_refresher_due' => $on->addMonths(6),
        ];
    }

    /** Conducted on a given date, refresher due N months later. */
    public function conductedOn(string $date, int $refresherMonths = 6): static
    {
        $on = CarbonImmutable::parse($date);

        return $this->state(fn () => ['conducted_on' => $on, 'next_refresher_due' => $on->addMonths($refresherMonths)]);
    }
}
