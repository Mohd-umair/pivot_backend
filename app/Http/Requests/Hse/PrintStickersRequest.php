<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

use App\Models\Employee;
use App\Services\Hse\HelmetStickerSheet;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * POST /helmet-tags/print. Every worker must be in the user's projects
 * (ProjectScope) and the user must hold qr.tags.print on each worker's project.
 */
final class PrintStickersRequest extends FormRequest
{
    /** At most 10 A4 pages in one request. */
    public const int MAX = HelmetStickerSheet::PER_PAGE * 10;

    /** @var Collection<int, Employee>|null */
    private ?Collection $employees = null;

    public function authorize(): bool
    {
        return true; // per-worker check in after(), once the ids are known to be valid
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'employee_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX],
            'employee_ids.*' => ['required', 'string', 'size:26', 'distinct'],
            'mode' => ['required', Rule::in(['preview', 'print'])],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            /** @var list<string> $ids */
            $ids = $this->input('employee_ids');
            $found = $this->employees();
            if ($found->count() !== count($ids)) {
                $validator->errors()->add('employee_ids', 'Some selected workers were not found.');

                return;
            }
            foreach ($found as $employee) {
                Gate::authorize('printQr', $employee);
            }
        }];
    }

    public function isPrint(): bool
    {
        return $this->validated('mode') === 'print';
    }

    /**
     * The selected workers in the order they were sent.
     *
     * @return Collection<int, Employee>
     */
    public function employees(): Collection
    {
        if ($this->employees === null) {
            /** @var list<string> $ids */
            $ids = $this->input('employee_ids', []);
            $order = array_flip($ids);
            $this->employees = Employee::query()
                ->with('currentProject:id,public_id,code,name')
                ->whereIn('public_id', $ids)
                ->get()
                ->sortBy(fn (Employee $e): int => $order[$e->public_id] ?? 0)
                ->values();
        }

        return $this->employees;
    }
}
