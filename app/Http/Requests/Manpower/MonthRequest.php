<?php

declare(strict_types=1);

namespace App\Http\Requests\Manpower;

use App\Support\BusinessDate;

/** The manpower record of a month (GET), its confirmation (POST confirm) or opening it again (POST reopen). */
final class MonthRequest extends MonthlyRequest
{
    protected function permission(): string
    {
        return match (true) {
            $this->routeIs('*.export') => 'manpower.month.export',
            $this->routeIs('*.confirm') => 'manpower.month.confirm',
            $this->routeIs('*.reopen') => 'manpower.month.reopen',
            default => 'manpower.month.view',
        };
    }

    /** @return array<string, mixed> */
    protected function changeRules(): array
    {
        if ($this->routeIs('*.reopen')) {
            return ['reason' => ['required', 'string', 'max:500']];
        }

        return [
            'month' => ['required', 'date_format:Y-m', 'before:'.substr(BusinessDate::today(), 0, 7)],
            // What the user saw: a record that changed since is not confirmed.
            'man_days' => ['required', 'integer', 'min:0'],
            'minutes' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['month.before' => 'The month must be over before it can be confirmed.', 'reason.required' => 'Write the reason.'];
    }
}
