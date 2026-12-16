<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BloodGroup;
use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'employee_no' => (string) fake()->unique()->numberBetween(10000, 99999),
            'full_name' => fake()->name(),
            'contract_type' => fake()->randomElement([ContractType::Labour, ContractType::Labour, ContractType::Labour, ContractType::Staff]),
            'blood_group' => fake()->randomElement(BloodGroup::cases()),
            'status' => EmployeeStatus::Active,
            'joining_date' => fake()->dateTimeBetween('-5 years', '-1 month'),
        ];
    }

    public function onProject(Project $project): static
    {
        return $this->state(fn () => ['company_id' => $project->company_id, 'current_project_id' => $project->id]);
    }
}
