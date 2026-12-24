<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Http\Requests\Hse\PpeIssueRequest;
use App\Models\User;
use App\Services\Ppe\PpeRegister;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The same new PPE for several workers: everything PPE for one worker has,
 * plus the workers. Each one must be on a project where the user may give PPE
 * (the controller finds them through PpeWorkerQuery). When workers still hold
 * a valid item, `still_valid` says what to do: skip those items for them, or
 * give them anyway; without it the API asks.
 */
final class PpeBulkIssueRequest extends PpeIssueRequest
{
    public const int MAX_WORKERS = 500;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && app(PpeRegister::class)->canIssue($user);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['issue_type'], $rules['give_anyway']);

        return [
            ...$rules,
            ...self::workerRules(),
            'still_valid' => ['sometimes', 'nullable', Rule::in(['skip', 'give'])],
        ];
    }

    /** @return array<string, list<string>> */
    public static function workerRules(): array
    {
        return [
            'employees' => ['required', 'array', 'min:1', 'max:'.self::MAX_WORKERS],
            'employees.*' => ['string', 'max:26', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'employees.required' => 'Choose at least one worker.',
            'employees.max' => 'Choose at most '.self::MAX_WORKERS.' workers at a time.',
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                $this->checkDeduction($validator);
            }
        }];
    }

    /** @return list<string> */
    public function employeeIds(): array
    {
        /** @var list<string> $ids */
        $ids = array_values((array) $this->validated('employees'));

        return $ids;
    }

    /** @return 'skip'|'give'|null */
    public function stillValid(): ?string
    {
        $choice = $this->validated('still_valid');

        return $choice === 'skip' || $choice === 'give' ? $choice : null;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = parent::payload();
        unset($data['employees'], $data['still_valid']);

        return [...$data, 'issue_type' => 'new'];
    }
}
