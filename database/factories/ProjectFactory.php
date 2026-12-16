<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProjectStatus;
use App\Models\Company;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'code' => 'P'.fake()->unique()->numberBetween(100, 999).fake()->randomElement(['', 'A', 'B', 'C']),
            'name' => fake()->streetName().' Project',
            'client' => fake()->company(),
            'location_city' => fake()->randomElement(['Abu Dhabi', 'Dubai', 'Sharjah', 'Al Ain']),
            'status' => ProjectStatus::Active,
            'is_head_office' => false,
        ];
    }
}
