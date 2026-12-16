<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ScreeningResult;
use App\Enums\ScreeningType;
use App\Models\Employee;
use App\Models\MedicalScreening;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicalScreening>
 */
class MedicalScreeningFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'project_id' => Project::factory(),
            'screening_type' => ScreeningType::PreEmployment,
            'screened_on' => fake()->dateTimeBetween('-1 year', 'now'),
            'result' => ScreeningResult::Fit,
            'observations' => fake()->sentence(),
            'screened_by' => fake()->name(),
        ];
    }
}
