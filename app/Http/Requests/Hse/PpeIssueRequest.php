<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

use App\Enums\PpeIssueType;
use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** PPE handed to one worker: issue type, date and one or more lines (item, qty, size). */
final class PpeIssueRequest extends HseRecordRequest
{
    /** The PPE role (ppe.issue) may give PPE without the rest of the HSE part. */
    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return $employee instanceof Employee && ($this->user()?->can('issuePpe', $employee) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'issue_type' => [$this->required(), Rule::enum(PpeIssueType::class)],
            'issued_on' => [$this->required(), ...self::pastDate()],
            'items' => [$this->required(), 'array', 'min:1', 'max:30'],
            'items.*.item' => ['required', 'string', self::lookup('ppe_items')],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.size' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return ['items.required' => 'Add at least one PPE item.', 'items.min' => 'Add at least one PPE item.'];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();
        if (isset($data['items']) && is_array($data['items'])) {
            $ids = DB::table('ppe_items')->pluck('id', 'public_id');
            $data['items'] = array_values(array_map(static fn (array $line): array => [
                'ppe_item_id' => (int) $ids[$line['item']],
                'qty' => (int) $line['qty'],
                'size' => isset($line['size']) && is_string($line['size']) ? $line['size'] : null,
            ], $data['items']));
        }

        return $data;
    }
}
