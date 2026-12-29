<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\AlertChannel;
use App\Enums\AlertEvent;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST) or change (PATCH, every field optional) an alert rule.
 * Recipients are roles, sent as role public ids and stored as role ids.
 */
final class AlertRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'admin.alert-rules.add' : 'admin.alert-rules.edit') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'event' => [$required, Rule::enum(AlertEvent::class)],
            'days_before' => [$required, 'integer', 'min:0', 'max:365'],
            'channel' => [$required, Rule::enum(AlertChannel::class)],
            'recipient_roles' => [$required, 'array', 'min:1', 'max:50'],
            'recipient_roles.*' => ['string', 'distinct', Rule::exists('roles', 'public_id')->whereNull('deleted_at')],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['recipient_roles.min' => 'Choose at least one role to receive this alert.'];
    }

    /** @return array<string, mixed> model attributes */
    public function ruleAttributes(): array
    {
        $data = $this->safe()->except('recipient_roles');
        if ($this->has('recipient_roles')) {
            /** @var list<string> $roles */
            $roles = $this->validated('recipient_roles');
            $data['recipient_role_ids'] = Role::query()->whereIn('public_id', $roles)->orderBy('id')->pluck('id')->all();
        }

        return $data;
    }
}
