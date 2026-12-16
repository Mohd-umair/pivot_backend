<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Auth\TemporaryPasswordGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * First Super Admin from SUPER_ADMIN_* in .env. If no password is set, a
 * strong random one is generated, printed ONCE, and must be changed at
 * first login. Never commits or logs a known default password.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array{name: string, email: string, password: string|null} $config */
        $config = config('induction.super_admin');
        $email = Str::lower($config['email']);

        if (User::query()->where('email', $email)->exists()) {
            return;
        }

        $generated = blank($config['password']);
        $password = $generated ? app(TemporaryPasswordGenerator::class)->generate(20) : (string) $config['password'];

        $user = User::query()->create([
            'company_id' => Company::query()->where('code', 'PIVOT')->valueOrFail('id'),
            'name' => $config['name'],
            'email' => $email,
            'password' => $password,
        ]);
        $user->forceFill(['must_change_password' => true, 'email_verified_at' => now()])->save();

        $systemRole = Role::query()->where('is_system', true)->firstOrFail();

        UserRoleAssignment::query()->create([
            'user_id' => $user->id,
            'role_id' => $systemRole->id,
            'project_id' => null, // company-wide
        ]);

        $this->command?->warn("Super Admin created: {$email}");
        if ($generated) {
            $this->command?->warn("Generated password (shown once, change it at first login): {$password}");
        }
    }
}
