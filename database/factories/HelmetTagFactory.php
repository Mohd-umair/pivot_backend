<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\HelmetTagStatus;
use App\Models\Employee;
use App\Models\HelmetTag;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<HelmetTag>
 */
class HelmetTagFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'tag_code' => Str::lower(Str::random(20)),
            'status' => HelmetTagStatus::Active,
            'issued_at' => now(),
        ];
    }
}
