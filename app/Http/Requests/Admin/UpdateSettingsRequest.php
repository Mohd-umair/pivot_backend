<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Change one or more business settings. Only keys declared in
 * config('induction.default_settings') can be written, each with its rules.
 */
final class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admin.settings.edit') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [];
        foreach (self::catalog() as $key => $setting) {
            $rules[$key] = ['sometimes', 'required', ...($setting['rules'] ?? [])];
        }

        return $rules;
    }

    /** @return array<string, array{value: mixed, label?: string, description?: string, rules?: list<string>}> */
    public static function catalog(): array
    {
        /** @var array<string, array{value: mixed, label?: string, description?: string, rules?: list<string>}> */
        return config('induction.default_settings', []);
    }
}
