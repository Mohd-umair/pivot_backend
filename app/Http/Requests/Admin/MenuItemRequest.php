<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Contracts\Auth\PermissionCatalog;
use App\Enums\MenuItemType;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST) or edit (PUT) one sidebar menu item.
 * Field rules here; tree rules (section only at the top, parent must be a
 * section or group, no loops) are checked by MenuManager, which sees the
 * whole tree.
 */
final class MenuItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'admin.menu.add' : 'admin.menu.edit') ?? false;
    }

    protected function prepareForValidation(): void
    {
        // Blank form fields arrive as "" from the Angular form: treat as "not set".
        $clean = [];
        foreach (['icon', 'route', 'external_url', 'permission_key', 'badge_source', 'parent_id'] as $key) {
            if ($this->has($key) && $this->input($key) === '') {
                $clean[$key] = null;
            }
        }
        $this->merge($clean);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $catalog = app(PermissionCatalog::class);

        return [
            'type' => ['required', Rule::enum(MenuItemType::class)],
            'label' => ['required', 'string', 'max:100'],
            'parent_id' => ['nullable', 'integer', Rule::exists('menu_items', 'id')->whereNull('deleted_at')],
            'icon' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/'],
            'route' => ['nullable', 'string', 'max:200', 'regex:#^/[A-Za-z0-9/_\-]*$#'],
            'external_url' => ['nullable', 'string', 'max:500', 'url:http,https'],
            'open_in_new_tab' => ['sometimes', 'boolean'],
            'permission_key' => ['nullable', 'string', Rule::in($catalog->keys())],
            'badge_source' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_.]+$/'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'icon.regex' => 'Use a Material Symbols icon name, such as "dashboard" (lower case, digits and _).',
            'route.regex' => 'An app route starts with "/" and has only letters, digits, "/", "-" and "_", such as "/employees".',
            'permission_key.in' => 'Choose a permission from the list. An unknown key would hide this item from everyone.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if ($this->input('type') === MenuItemType::Link->value && empty($this->input('route')) && empty($this->input('external_url'))) {
                $validator->errors()->add('route', 'A link needs an app route or an external URL.');
            }
            if ($this->input('type') === MenuItemType::Section->value && $this->input('parent_id') !== null) {
                $validator->errors()->add('parent_id', 'A section can only be at the top level.');
            }
        });
    }

    /** @return array<string, mixed> model attributes */
    public function itemAttributes(): array
    {
        return $this->validated();
    }
}
