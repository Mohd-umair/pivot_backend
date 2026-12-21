<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AlertChannel;
use App\Enums\AlertEvent;
use App\Models\AlertRule;
use App\Models\Company;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Default alert rules from the Build Plan (Phase 6 sends them): refresher,
 * certificate and ID expiry, 30 days ahead, to the HSE roles; PPE expiry to
 * the PPE roles and the site HSE admin, each by email and in the app (bell).
 * Recipients are stored as role ids; the role NAMES below are seed data only,
 * never code logic. Created once per event and channel (re-running adds only
 * missing ones); admins edit them in the UI.
 */
class AlertRuleSeeder extends Seeder
{
    private const array RECIPIENT_ROLES = ['HSE Admin', 'HSE Manager', 'HO Database Manager'];

    private const array PPE_RECIPIENT_ROLES = ['PPE Officer', 'PPE Store Keeper', 'HSE Admin'];

    public function run(): void
    {
        $companyId = Company::query()->where('code', 'PIVOT')->value('id');
        if ($companyId === null) {
            return;
        }

        $dueSoonDays = (int) (config('induction.default_settings.due_soon_days.value') ?? 30);

        foreach (AlertEvent::cases() as $event) {
            /** @var list<int> $recipients */
            $recipients = Role::query()
                ->whereIn('name', $event === AlertEvent::PpeExpiry ? self::PPE_RECIPIENT_ROLES : self::RECIPIENT_ROLES)
                ->orderBy('id')->pluck('id')->values()->all();

            foreach (AlertChannel::cases() as $channel) {
                AlertRule::withTrashed()->firstOrCreate(
                    ['company_id' => $companyId, 'event' => $event->value, 'channel' => $channel->value],
                    [
                        'days_before' => $event === AlertEvent::RefresherOverdue ? 0 : $dueSoonDays,
                        'recipient_role_ids' => $recipients,
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}
