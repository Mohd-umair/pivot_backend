<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\IdentityDocumentType;
use App\Models\Employee;
use App\Models\EmployeeIdentityDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeIdentityDocument>
 */
class EmployeeIdentityDocumentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'doc_type' => IdentityDocumentType::Passport,
            'doc_number' => strtoupper(fake()->unique()->bothify('??#######')),
            'issue_date' => fake()->dateTimeBetween('-5 years', '-1 year'),
            'expiry_date' => fake()->dateTimeBetween('+1 month', '+5 years'),
        ];
    }

    public function emiratesId(): static
    {
        return $this->state(fn () => [
            'doc_type' => IdentityDocumentType::EmiratesId,
            'doc_number' => '784-'.fake()->numerify('####-#######-#'),
        ]);
    }
}
