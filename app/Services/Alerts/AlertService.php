<?php

declare(strict_types=1);

namespace App\Services\Alerts;

use App\Contracts\Auth\PermissionResolver;
use App\Enums\AlertChannel;
use App\Enums\AlertEvent;
use App\Models\AlertRule;
use App\Models\Project;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Support\Alerts\AlertDigest;
use App\Support\Auth\ComplianceVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Daily compliance alerts, driven entirely by alert_rules (admin data):
 * each active rule names an event, how many days ahead to look, a channel
 * and the RECIPIENT ROLES. A recipient's role assignments decide what they get:
 *
 *  - role held on a project        -> one digest per project, for that project
 *  - role held company-wide (NULL) -> one all-projects digest
 *
 * So a site HSE Admin gets the digest of their site, and a head-office
 * role assigned company-wide gets one digest covering every project, with
 * no role name anywhere in code. Each recipient gets at most one digest per
 * project (or one all-projects digest) per channel, combining all events
 * that apply to them; empty digests are not sent. A recipient also needs the
 * permission of the event (AlertEvent::permissions), else it is left out.
 *
 * @phpstan-import-type FoundItem from AlertItemFinder
 * @phpstan-import-type DigestSection from AlertDigest
 *
 * @phpstan-type Planned array{user: User, channel: AlertChannel, digest: AlertDigest}
 */
final class AlertService
{
    /** @var array<string, list<FoundItem>> finder results for this run, per company|event|days */
    private array $found = [];

    public function __construct(
        private readonly AlertItemFinder $finder,
        private readonly DigestChannels $channels,
        private readonly PermissionResolver $permissions,
    ) {}

    /**
     * Everything that would be sent today, without sending it.
     *
     * @return list<Planned>
     */
    public function plan(CarbonImmutable $today, ?int $companyId = null): array
    {
        $this->found = [];
        $rules = AlertRule::query()
            ->where('is_active', true)
            ->when($companyId !== null, fn (Builder $q) => $q->where('company_id', $companyId))
            ->orderBy('id')
            ->get();

        $planned = [];
        foreach ($rules->groupBy('company_id') as $company => $companyRules) {
            foreach ($this->planCompany((int) $company, array_values($companyRules->all()), $today) as $item) {
                $planned[] = $item;
            }
        }

        return $planned;
    }

    /**
     * Plan and hand every digest to its channel (the channel queues it).
     *
     * @return list<Planned> what was sent
     */
    public function send(CarbonImmutable $today, ?int $companyId = null): array
    {
        $sent = [];
        foreach ($this->plan($today, $companyId) as $planned) {
            $channel = $this->channels->for($planned['channel']);
            if ($channel === null || ! $channel->canReach($planned['user'])) {
                continue;
            }
            $channel->send($planned['user'], $planned['digest']);
            $sent[] = $planned;
        }

        activity('alerts')
            ->withProperties(['date' => $today->toDateString(), 'digests' => count($sent), 'recipients' => count(array_unique(array_map(fn (array $p): int => $p['user']->id, $sent)))])
            ->event('sent')
            ->log('Daily compliance alerts sent');

        return $sent;
    }

    /**
     * @param  list<AlertRule>  $rules
     * @return list<Planned>
     */
    private function planCompany(int $companyId, array $rules, CarbonImmutable $today): array
    {
        // channel => user id => ['all' => [event => days], 'projects' => [project id => [event => days]]]
        $grants = [];
        $users = [];

        foreach ($rules as $rule) {
            /** @var list<int> $roleIds */
            $roleIds = array_values(array_filter(array_map('intval', (array) $rule->recipient_role_ids)));
            if ($roleIds === []) {
                continue;
            }

            $assignments = UserRoleAssignment::query()
                ->current($today)
                ->whereIn('role_id', $roleIds)
                ->whereHas('user', fn (Builder $q) => $q->where('is_active', true)->where('company_id', $companyId))
                ->with('user')
                ->get();

            foreach ($assignments as $assignment) {
                /** @var User $user */
                $user = $assignment->user;
                $users[$user->id] = $user;
                $days = $rule->event->usesDaysBefore() ? $rule->days_before : 0;
                $channel = $rule->channel->value;
                $event = $rule->event->value;
                $projectId = $assignment->project_id;

                if ($projectId === null) {
                    $grants[$channel][$user->id]['all'][$event] = max($grants[$channel][$user->id]['all'][$event] ?? 0, $days);
                } else {
                    $grants[$channel][$user->id]['projects'][$projectId][$event] = max($grants[$channel][$user->id]['projects'][$projectId][$event] ?? 0, $days);
                }
            }
        }

        $projects = Project::query()->where('company_id', $companyId)->get(['id', 'code', 'name'])->keyBy('id');
        $planned = [];

        foreach ($grants as $channel => $byUser) {
            foreach ($byUser as $userId => $grant) {
                $user = $users[$userId];
                /** @var array<string, int> $allEvents */
                $allEvents = $grant['all'] ?? [];

                if ($allEvents !== []) {
                    $digest = $this->digest($user, $companyId, null, $allEvents, $today, 'All projects');
                    if ($digest !== null) {
                        $planned[] = ['user' => $user, 'channel' => AlertChannel::from($channel), 'digest' => $digest];
                    }
                }

                /** @var array<int, array<string, int>> $byProject */
                $byProject = $grant['projects'] ?? [];
                foreach ($byProject as $projectId => $events) {
                    // Already covered by the all-projects digest (with at least as many days).
                    $events = array_filter($events, fn (int $days, string $event): bool => ($allEvents[$event] ?? -1) < $days, ARRAY_FILTER_USE_BOTH);
                    $project = $projects->get($projectId);
                    if ($events === [] || $project === null) {
                        continue;
                    }
                    $digest = $this->digest($user, $companyId, $projectId, $events, $today, "{$project->code} · {$project->name}");
                    if ($digest !== null) {
                        $planned[] = ['user' => $user, 'channel' => AlertChannel::from($channel), 'digest' => $digest];
                    }
                }
            }
        }

        return $planned;
    }

    /** @param array<string, int> $events event => days_before */
    private function digest(User $user, int $companyId, ?int $projectId, array $events, CarbonImmutable $today, string $scope): ?AlertDigest
    {
        $limit = max(1, (int) config('induction.alerts.max_items_per_section', 50));
        $appUrl = rtrim((string) config('induction.frontend_url'), '/');
        $codes = $projectId === null
            ? Project::query()->where('company_id', $companyId)->pluck('code', 'id')->all()
            : [];

        $sections = [];
        foreach (AlertEvent::cases() as $event) { // fixed order in the mail
            if (! array_key_exists($event->value, $events)) {
                continue;
            }
            $days = $events[$event->value];
            $items = $this->items($companyId, $event, $days, $today);
            if ($projectId !== null) {
                $items = array_values(array_filter($items, fn (array $i): bool => $i['project_id'] === $projectId));
            }
            $allowed = $this->permissions->for($user)->projectIdsWithAny(...$event->permissions());
            $items = array_values(array_filter($items, static fn (array $i): bool => ComplianceVisibility::covers($allowed, $i['project_id'])));
            if ($items === []) {
                continue;
            }

            $section = $event->profileSection();
            $sections[] = [
                'event' => $event->value,
                'title' => $event->label(),
                'days_before' => $event->usesDaysBefore() ? $days : null,
                'note' => $event->note($days),
                'total' => count($items),
                'items' => array_map(fn (array $i): array => [
                    'employee_no' => $i['employee_no'],
                    'full_name' => $i['full_name'],
                    'project' => $i['project_id'] === null ? null : ($codes[$i['project_id']] ?? null),
                    'label' => $i['label'],
                    'due_on' => $i['due_on'],
                    'overdue' => $i['overdue'],
                    'status' => $i['overdue'] ? ($event->usesDaysBefore() && $event !== AlertEvent::RefresherDue ? 'Expired' : 'Overdue') : 'Due soon',
                    'url' => "{$appUrl}/employees/{$i['public_id']}".($section === null ? '' : "?section={$section}"),
                ], array_slice($items, 0, $limit)),
            ];
        }

        return $sections === [] ? null : new AlertDigest($user->name, $scope, $projectId === null, $today->toDateString(), $sections, $appUrl);
    }

    /** @return list<FoundItem> */
    private function items(int $companyId, AlertEvent $event, int $days, CarbonImmutable $today): array
    {
        return $this->found["{$companyId}|{$event->value}|{$days}"] ??= $this->finder->find($companyId, $event, $days, $today);
    }
}
