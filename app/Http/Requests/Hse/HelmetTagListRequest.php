<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

use App\Http\Requests\Employees\IndexEmployeesRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filters of the QR & Stickers page (GET /helmet-tags, /helmet-tags/summary,
 * /helmet-tags/ids). Same meaning as the employee list's filters; the route
 * already requires qr.tags.view on some project.
 */
final class HelmetTagListRequest extends FormRequest
{
    private const array FILTERS = ['search', 'project', 'project.*', 'status', 'status.*', 'tag', 'sort', 'direction'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
            ...array_intersect_key(IndexEmployeesRequest::filterRules(), array_flip(self::FILTERS)),
        ];
    }

    /**
     * @return array{search?: string|null, project?: list<string>, status?: list<string>, tag?: string|null, sort?: string|null, direction?: string|null}
     */
    public function filters(): array
    {
        /** @var array{search?: string|null, project?: list<string>, status?: list<string>, tag?: string|null, sort?: string|null, direction?: string|null} */
        return array_diff_key($this->validated(), array_flip(['page', 'per_page']));
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', 50);
    }
}
