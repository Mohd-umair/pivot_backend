<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Contracts\Settings\SettingsRepository;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Business settings (Admin > Settings), route group can:settings.manage.
 * Every change is written to the activity log (log "settings").
 */
final class SettingController extends Controller
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->present()]);
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $changes */
        $changes = $request->validated();

        foreach ($changes as $key => $value) {
            $old = $this->settings->get($key);
            $value = is_numeric($value) ? (int) $value : $value;
            if ($old === $value) {
                continue;
            }
            $this->settings->set($key, $value, $user->id);
            activity('settings')->causedBy($user)->event('updated')
                ->withProperties(['setting' => $key, 'old' => $old, 'new' => $value])
                ->log("Setting {$key} changed");
        }

        return response()->json(['data' => $this->present()]);
    }

    /** @return list<array{key: string, label: string, description: string|null, value: mixed, default: mixed, type: string}> */
    private function present(): array
    {
        $out = [];
        foreach (UpdateSettingsRequest::catalog() as $key => $setting) {
            $out[] = [
                'key' => $key,
                'label' => $setting['label'] ?? $key,
                'description' => $setting['description'] ?? null,
                'value' => $this->settings->get($key, $setting['value']),
                'default' => $setting['value'],
                'type' => in_array('integer', $setting['rules'] ?? [], true) ? 'integer' : 'string',
            ];
        }

        return $out;
    }
}
