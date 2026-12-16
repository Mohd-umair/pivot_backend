<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Employee;
use App\Models\EmployeeEmergencyContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeEmergencyContact>
 */
class EmployeeEmergencyContactFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'contact_name' => fake()->name(),
            'relationship' => fake()->randomElement(['Brother', 'Wife', 'Father', 'Friend', 'Cousin']),
            'phone' => '+9715'.fake()->numerify('########'),
            'is_primary' => true,
        ];
    }
}
