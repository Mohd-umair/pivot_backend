<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CertificateType;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmployeeCertificate>
 */
class EmployeeCertificateFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'certificate_type_id' => fn () => CertificateType::withTrashed()->firstOrCreate(['name' => 'Rigger'])->id,
            'certificate_no' => fake()->bothify('CERT-#####'),
            'provider' => fake()->company(),
            'issued_on' => fake()->dateTimeBetween('-2 years', '-1 month'),
            'expires_on' => fake()->dateTimeBetween('+1 month', '+2 years'),
        ];
    }
}
