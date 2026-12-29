<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\Auth\PermissionCatalog;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\ActivityPresenter;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * The "Change history" of one role: its entries of the audit log in words a
 * person can read. Part of the role, so it needs admin.roles.view only (the
 * full Audit log page keeps its own permission).
 */
final readonly class RoleHistory
{
    private const int LIMIT = 100;

    public function __construct(private PermissionCatalog $catalog, private ActivityPresenter $presenter) {}

    /** @return list<array<string, mixed>> newest first */
    public function of(Role $role): array
    {
        $activities = Activity::query()->with('causer')
            ->where('subject_type', $role->getMorphClass())->where('subject_id', $role->id)
            ->latest('id')->limit(self::LIMIT)->get();
        $names = $this->presenter->names($activities);
        $labels = [];
        foreach ($this->catalog->grouped() as $module) {
            foreach ($module['permissions'] as $permission) {
                $labels[$permission['key']] = "{$module['label']}: {$permission['label']}";
            }
        }

        return array_values($activities->map(function (Activity $a) use ($names, $labels): array {
            /** @var Collection<string, mixed>|null $properties */
            $properties = $a->properties;
            $causer = $a->causer;
            $reason = $properties?->get('reason');

            return [
                'at' => $a->created_at?->toIso8601String(),
                'event' => $a->event,
                'by' => $causer instanceof User ? $causer->name : null,
                'granted' => $this->labels($properties?->get('granted'), $labels),
                'revoked' => $this->labels($properties?->get('revoked'), $labels),
                'changes' => $a->event === 'updated' ? $this->presenter->changes($a, $names) : [],
                'reason' => is_string($reason) ? $reason : null,
            ];
        })->all());
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<string> a permission that left the catalog keeps its key
     */
    private function labels(mixed $keys, array $labels): array
    {
        if (! is_array($keys)) {
            return [];
        }

        return array_values(array_map(
            fn (mixed $key): string => $labels[(string) $key] ?? (string) $key,
            array_filter($keys, is_string(...)),
        ));
    }
}
