<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Models\Position;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A choice about one designation, for the charts of all projects. Only what is sent changes:
 * `show_on_chart` (true, false, null = automatic) or `works_under` (a designation, null = nobody).
 * The route asks for org-chart.designations.edit.
 */
final class DesignationRequest extends FormRequest
{
    private ?Position $under = null;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'show_on_chart' => ['sometimes', 'nullable', 'boolean'],
            'works_under' => ['sometimes', 'nullable', 'string', 'ulid'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->has('show_on_chart') && ! $this->has('works_under')) {
                $validator->errors()->add('show_on_chart', 'Nothing to save.');
            }
            if ($validator->errors()->isEmpty() && is_string($id = $this->input('works_under'))) {
                $this->under = Position::query()->where('public_id', $id)->first();
                if ($this->under === null) {
                    $validator->errors()->add('works_under', 'Choose a designation from the list.');
                }
            }
        }];
    }

    public function setsStructure(): bool
    {
        return $this->has('works_under');
    }

    public function under(): ?Position
    {
        return $this->under;
    }
}
