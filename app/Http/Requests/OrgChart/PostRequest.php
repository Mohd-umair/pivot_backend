<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Models\OrgChartMember;
use App\Services\Manpower\ManpowerAccess;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/** Add a vacant post to a chart (POST), or change one (PUT): a box with a title and nobody in it yet. */
final class PostRequest extends PlacementRequest
{
    public function authorize(ManpowerAccess $access): bool
    {
        $post = $this->current();

        // A post is changed on its own chart, and only while it is vacant.
        return parent::authorize($access) && ($post === null || ($post->isVacant() && $post->project_id === $this->project()->id));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($title = $this->input('title'))) {
            $this->merge(['title' => Str::squish($title)]);
        }
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), 'title' => ['required', 'string', 'max:120']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['title.required' => 'Type what the post is called, for example Site Engineer.'];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                $this->checkPlace($validator);
            }
        }];
    }

    /** The post in the address; null when adding one. */
    public function current(): ?OrgChartMember
    {
        $post = $this->route('member');

        return $post instanceof OrgChartMember ? $post : null;
    }

    public function title(): string
    {
        return (string) $this->validated('title');
    }
}
