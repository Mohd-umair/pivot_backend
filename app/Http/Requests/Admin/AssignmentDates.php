<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared validity-date rules for granting and editing role assignments (DATE, yyyy-mm-dd).
 * The end date may be today (the role still works today) but never a past day:
 * to end a role now, remove it.
 */
final class AssignmentDates
{
    /** @return array<string, mixed> */
    public static function rules(FormRequest $request): array
    {
        $validTo = ['present', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.BusinessDate::today()];
        if ($request->filled('valid_from')) {
            $validTo[] = 'after_or_equal:valid_from';
        }

        return [
            'valid_from' => ['present', 'nullable', 'date_format:Y-m-d'],
            'valid_to' => $validTo,
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return ['valid_to.after_or_equal' => 'The end date cannot be in the past or before the start date.'];
    }
}
