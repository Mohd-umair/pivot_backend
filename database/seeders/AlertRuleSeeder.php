<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AlertEvent;
use App\Models\AlertRule;
use App\Models\Company;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Default alert rules from the Build Plan (Phase 6 sends them): refresher,
 * certificate and ID expiry, 30 days ahead, to the HSE roles. Recipients are
 * stored as role ids; the role NAMES below are seed data only, never code
 * logic. Created once per event; admins edit them in the UI afterwards.
 */
class AlertRuleSeeder extends Seeder
{
    private const array RECIPIENT_ROLES = ['HSE Admin', 'HSE Manager', 'HO Database Manager'];

    public function run(): void
    {
        $companyId = Company::query()->where('code', 'PIVOT')->value('id');
        if ($companyId === null) {
            return;
        }

        /** @var list<int> $recipients */
        $recipients = Role::query()->whereIn('name', self::RECIPIENT_ROLES)->pluck('id')->values()->all();
        $dueSoonDays = (int) (config('induction.default_settings.due_soon_days.value') ?? 30);

        foreach (AlertEvent::cases() as $event) {
            AlertRule::withTrashed()->firstOrCreate(
                ['company_id' => $companyId, 'event' => $event->value],
                [
                    'days_before' => $event === AlertEvent::RefresherOverdue ? 0 : $dueSoonDays,
                    'channel' => 'mail',
                    'recipient_role_ids' => $recipients,
                    'is_active' => true,
                ],
            );
        }
    }
}
