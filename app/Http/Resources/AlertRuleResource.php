<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AlertRule;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property AlertRule $resource
 */
final class AlertRuleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $rule = $this->resource;
        /** @var list<int> $ids */
        $ids = array_map('intval', (array) $rule->recipient_role_ids);
        $roles = Role::query()->withTrashed()->whereIn('id', $ids)->get()->keyBy('id');

        return [
            'id' => $rule->public_id,
            'event' => $rule->event->value,
            'event_label' => $rule->event->label(),
            'days_before' => $rule->days_before,
            'channel' => $rule->channel->value,
            'channel_label' => $rule->channel->label(),
            'recipients' => array_values(array_filter(array_map(function (int $id) use ($roles): ?array {
                $role = $roles->get($id);

                return $role === null ? null : [
                    'id' => $role->public_id,
                    'name' => $role->name,
                    'colour' => $role->colour,
                    'is_active' => $role->is_active && ! $role->trashed(),
                ];
            }, $ids))),
            'is_active' => $rule->is_active,
            'updated_at' => $rule->updated_at?->toIso8601String(),
        ];
    }
}
