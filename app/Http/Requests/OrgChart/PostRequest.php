<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Models\OrgChartMember;
use App\Models\Position;
use App\Services\Manpower\ManpowerAccess;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Add vacant posts to a chart (POST), or change one (PUT). A post has a
 * designation from the list of positions, an own name, or both; `count` adds
 * several of the same at once.
 */
final class PostRequest extends PlacementRequest
{
    private ?Position $position = null;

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
        return [
            ...parent::rules(),
            'position' => ['sometimes', 'nullable', 'string', 'ulid'],
            'title' => ['required_without:position', 'nullable', 'string', 'max:120'],
            'count' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required_without' => 'Choose the position of the post, or type what the post is called.',
            'count.min' => 'Add at least one post.',
            'count.max' => 'Add up to 50 posts at a time.',
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if (is_string($id = $this->input('position'))) {
                $this->position = Position::query()->where('is_active', true)->where('public_id', $id)->first();
                if ($this->position === null) {
                    $validator->errors()->add('position', 'Choose a position from the list.');
                }
            }
            $this->checkPlace($validator);
        }];
    }

    /** The post in the address; null when adding one. */
    public function current(): ?OrgChartMember
    {
        $post = $this->route('member');

        return $post instanceof OrgChartMember ? $post : null;
    }

    /** @return array{position_id: int|null, post_title: string|null} */
    public function naming(): array
    {
        $title = $this->validated('title');

        return ['position_id' => $this->position?->id, 'post_title' => is_string($title) && $title !== '' ? $title : null];
    }

    /** How many posts to add. */
    public function count(): int
    {
        return $this->current() === null ? $this->integer('count', 1) : 1;
    }
}
