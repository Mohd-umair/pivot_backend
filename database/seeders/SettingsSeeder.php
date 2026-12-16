<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/** Writes default settings only where the key does not exist yet. */
class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array<string, array{value: mixed, description: string}> $defaults */
        $defaults = config('induction.default_settings', []);

        foreach ($defaults as $key => $setting) {
            Setting::withTrashed()->firstOrCreate(['key' => $key], [
                'value' => $setting['value'],
                'description' => $setting['description'],
            ]);
        }
    }
}
