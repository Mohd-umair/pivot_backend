<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Models\Position;
use App\Services\OrgChart\StaffRequirement;
use Illuminate\Validation\Validator;

/** How many posts of each designation the project needs: `needs` is a list of {position, count}. */
final class SaveRequirementRequest extends ChartRequest
{
    use ReadsRequirementScope;

    /** @var array<int, int> */
    private array $needs = [];

    protected function permission(): string
    {
        return 'org-chart.requirement.edit';
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...$this->scopeRules(),
            'needs' => ['required', 'array', 'max:1000'],
            'needs.*.position' => ['required', 'string', 'ulid', 'distinct'],
            'needs.*.count' => ['required', 'integer', 'min:0', 'max:'.StaffRequirement::MOST],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'needs.required' => 'Change at least one number.',
            'needs.*.count.required' => 'Type a number for every designation. Type 0 when none is needed.',
            'needs.*.count.integer' => 'Type whole numbers only.',
            'needs.*.count.min' => 'A number cannot be below 0.',
            'needs.*.count.max' => 'Type '.StaffRequirement::MOST.' or less for one designation.',
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $this->readScope($validator);
            $counts = $this->collect('needs')->pluck('count', 'position');
            $ids = Position::query()->whereIn('public_id', $counts->keys())->pluck('id', 'public_id');
            if ($ids->count() !== $counts->count()) {
                $validator->errors()->add('needs', 'A designation in the list does not exist any more. Open the page again.');

                return;
            }
            foreach ($counts as $position => $count) {
                $this->needs[$ids->get($position)] = (int) $count;
            }
        }];
    }

    /** @return array<int, int> id of the designation => how many posts */
    public function needs(): array
    {
        return $this->needs;
    }
}
