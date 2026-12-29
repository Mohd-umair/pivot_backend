<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\SensitiveAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Filters and paging of both audit lists (route group: can:admin.audit.view). */
final class AuditLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admin.audit.view') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'log' => ['nullable', 'string', 'max:50'],
            'event' => ['nullable', 'string', 'max:50'],
            'action' => ['nullable', Rule::enum(SensitiveAction::class)],
            'user' => ['nullable', 'string', 'max:26'],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['to.after_or_equal' => 'The To date must be on or after the From date.'];
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', 25);
    }

    /** @return array<string, string|null> */
    public function filters(): array
    {
        /** @var array<string, string|null> */
        return $this->safe()->except(['page', 'per_page']);
    }
}
