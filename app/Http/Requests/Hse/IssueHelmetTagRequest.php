<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

use App\Enums\HelmetTagStatus;
use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /employees/{employee}/helmet-tag: issue a tag, or reissue (a new code;
 * the current tag becomes "lost" or "revoked", default lost).
 */
final class IssueHelmetTagRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return $employee instanceof Employee && ($this->user()?->can('manageQr', $employee) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'old_tag' => ['nullable', Rule::in([HelmetTagStatus::Lost->value, HelmetTagStatus::Revoked->value])],
        ];
    }

    public function oldTagBecomes(): HelmetTagStatus
    {
        return HelmetTagStatus::from((string) ($this->validated('old_tag') ?? HelmetTagStatus::Lost->value));
    }
}
