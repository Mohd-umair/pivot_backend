<?php

declare(strict_types=1);

namespace App\Http\Resources\Me;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * One in-app notification. `data` is what the notification saved (for an
 * alert digest: title, scope, date, total and sections with their rows).
 *
 * @property DatabaseNotification $resource
 */
final class NotificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = $this->resource;
        /** @var array<string, mixed> $data */
        $data = (array) $row->data;

        return [
            'id' => $row->id,
            'type' => $row->type,
            'title' => (string) ($data['title'] ?? ''),
            'data' => $data,
            'read_at' => $row->read_at?->toIso8601String(),
            'created_at' => $row->created_at?->toIso8601String(),
        ];
    }
}
