<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Http\Requests\Hse\PpeIssueRequest;
use App\Models\PpeItemVariant;
use App\Models\User;
use App\Services\Ppe\PpeRegister;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The same new PPE for several workers: everything PPE for one worker has,
 * plus the workers. Each one must be on a project where the user may give PPE
 * (the controller finds them through PpeWorkerQuery). When workers still hold
 * a valid item, `still_valid` says what to do: skip those items for them, or
 * give them anyway; without it the API asks.
 *
 * A line's own variant, size and quantity are for everyone; `items.*.workers`
 * replaces them for the workers it names: [{employee, variant, size, qty}].
 * Those rows are checked here in one go, since there can be thousands.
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
            'items.*.workers' => ['sometimes', 'nullable', 'array', 'max:'.self::MAX_WORKERS],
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
                $this->checkWorkerSizes($validator);
            }
        }];
    }

    /** Every row names a chosen worker once, with a usable colour / size of that item and quantity. */
    private function checkWorkerSizes(Validator $validator): void
    {
        $chosen = array_flip((array) $this->input('employees'));
        foreach ((array) $this->input('items') as $i => $line) {
            $rows = $line['workers'] ?? null;
            if (! is_array($rows) || $rows === []) {
                continue;
            }
            $variants = PpeItemVariant::query()
                ->where('is_active', true)
                ->whereRelation('item', 'public_id', $line['item'])
                ->pluck('public_id')->flip();
            $seen = [];
            foreach ($rows as $row) {
                $worker = is_array($row) ? ($row['employee'] ?? null) : null;
                if (! is_string($worker) || ! isset($chosen[$worker]) || isset($seen[$worker]) || ! self::sizeIsValid($row, $variants)) {
                    $validator->errors()->add("items.{$i}.workers", 'Check the size and quantity of each worker.');
                    break;
                }
                $seen[$worker] = true;
            }
        }
    }

    /**
     * @param  array<mixed>  $row
     * @param  Collection<string, int>  $variants
     */
    private static function sizeIsValid(array $row, Collection $variants): bool
    {
        $variant = $row['variant'] ?? null;
        $size = $row['size'] ?? null;
        $qty = $row['qty'] ?? null;

        return ($variant === null || (is_string($variant) && $variants->has($variant)))
            && ($size === null || (is_string($size) && mb_strlen($size) <= 20))
            && is_int($qty) && $qty >= 1 && $qty <= 50;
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

        /** @var list<array{workers?: list<array{employee: string, variant?: string|null, size?: string|null, qty: int}>|null}> $lines */
        $lines = array_values((array) $this->validated('items'));
        $variants = PpeItemVariant::query()
            ->whereIn('public_id', array_unique(array_filter(array_merge(...array_map(
                static fn (array $line): array => array_column($line['workers'] ?? [], 'variant'), $lines,
            )))))
            ->pluck('id', 'public_id');
        foreach ($lines as $i => $line) {
            foreach ($line['workers'] ?? [] as $row) {
                $data['items'][$i]['workers'][$row['employee']] = [
                    'ppe_item_variant_id' => isset($row['variant']) ? (int) $variants[$row['variant']] : null,
                    'size' => $row['size'] ?? null,
                    'qty' => $row['qty'],
                ];
            }
        }

        return [...$data, 'issue_type' => 'new'];
    }
}
