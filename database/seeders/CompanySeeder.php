<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ProjectStatus;
use App\Models\Company;
use App\Models\Project;
use Illuminate\Database\Seeder;

class CompanySeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::withTrashed()->firstOrCreate(
            ['code' => 'PIVOT'],
            ['name' => 'Pivot Engineering & General Contracting'],
        );

        Project::withTrashed()->firstOrCreate(
            ['code' => 'HO'],
            ['company_id' => $company->id, 'name' => 'Head Office', 'status' => ProjectStatus::Active, 'is_head_office' => true],
        );
    }
}
