<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Shared validity-date rules for granting and editing role assignments (DATE, yyyy-mm-dd). */
final class AssignmentDates
{
    /** @return array<string, mixed> */
    public static function rules(FormRequest $request): array
    {
        $validTo = ['present', 'nullable', 'date_format:Y-m-d'];
        if ($request->filled('valid_from')) {
            $validTo[] = 'after_or_equal:valid_from';
        }

        return [
            'valid_from' => ['present', 'nullable', 'date_format:Y-m-d'],
            'valid_to' => $validTo,
        ];
    }
}
