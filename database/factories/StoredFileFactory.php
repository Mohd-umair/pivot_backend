<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FileCategory;
use App\Models\Company;
use App\Models\StoredFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoredFile>
 */
class StoredFileFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'disk' => 'local',
            'path' => 'private/'.fake()->uuid().'.pdf',
            'original_name' => fake()->word().'.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => fake()->numberBetween(10_000, 4_000_000),
            'sha256' => hash('sha256', fake()->uuid()),
            'category' => FileCategory::IdentityDocument,
        ];
    }
}
