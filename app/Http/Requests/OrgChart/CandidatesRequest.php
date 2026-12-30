<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Models\OrgChartMember;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use Illuminate\Validation\Validator;

/**
 * The people of the whole company who could take a vacant post of this chart.
 * It shows people of projects the user may not see otherwise, so it has a
 * permission of its own, next to the one for changing the chart.
 */
final class CandidatesRequest extends ChartRequest
{
    private ?OrgChartMember $post = null;

    protected function permission(): string
    {
        return 'org-chart.candidates.view';
    }

    public function authorize(ManpowerAccess $access): bool
    {
        /** @var User $user */
        $user = $this->user();

        return parent::authorize($access) && $access->can($user, 'org-chart.chart.edit', $this->project()->id);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'post' => ['required', 'string', 'ulid'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'others' => ['sometimes', 'boolean'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $this->post = OrgChartMember::query()->with('employee')->where('project_id', $this->project()->id)->where('public_id', $this->input('post'))->first();
            if ($this->post?->isVacant() !== true) {
                $validator->errors()->add('post', 'This vacant post is not here any more. Open the chart again.');
            }
        }];
    }

    public function vacantPost(): OrgChartMember
    {
        /** @var OrgChartMember */
        return $this->post;
    }

    /** null = no search: the first people of the list. */
    public function likePattern(): ?string
    {
        $search = trim((string) $this->validated('search'));

        return $search === '' ? null : '%'.addcslashes($search, '%_\\').'%';
    }
}
