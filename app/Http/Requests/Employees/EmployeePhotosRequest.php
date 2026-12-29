<?php

declare(strict_types=1);

namespace App\Http\Requests\Employees;

use Illuminate\Foundation\Http\FormRequest;

/** The employees on the screen whose small photos are wanted (route already requires employees.list.view). */
final class EmployeePhotosRequest extends FormRequest
{
    public const int MAX_PHOTOS = 50; // one page of the list

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'people' => ['required', 'array', 'max:'.self::MAX_PHOTOS],
            'people.*' => ['string', 'ulid'],
        ];
    }

    /** @return list<string> */
    public function people(): array
    {
        return array_values((array) $this->validated('people'));
    }
}
