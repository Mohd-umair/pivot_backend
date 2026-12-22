<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Imports\Ppe\PpeRegisterAnalyzer;
use App\Imports\Ppe\PpeRegisterField;
use App\Models\PpeItem;
use App\Models\PpeReason;
use App\Models\Project;
use App\Models\User;
use App\Services\Ppe\PpeRegister;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Options of an old PPE register import: the project the PPE was given on
 * (ppe.issue or hse.edit there), sheet, header row, columns, and what the
 * file's PPE descriptions and reasons mean.
 *
 * @phpstan-import-type Choices from PpeRegisterAnalyzer
 */
final class AnalysePpeRegisterImportRequest extends FormRequest
{
    private ?Project $project = null;

    public function authorize(): bool
    {
        $user = $this->user();
        $project = $this->project();

        // An unknown project fails validation (422) rather than authorization.
        return $user instanceof User && ($project === null || app(PpeRegister::class)->canIssue($user, $project->id));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $fields = array_map(fn (PpeRegisterField $f): string => $f->value, PpeRegisterField::cases());
        $rules = [
            'project' => ['required', 'string', 'exists:projects,public_id,deleted_at,NULL'],
            'sheet' => ['required', 'string', 'max:100'],
            'header_row' => ['required', 'integer', 'min:1', 'max:100'],
            'mapping' => ['sometimes', 'nullable', 'array:'.implode(',', $fields)],
            'items' => ['sometimes', 'array', 'max:500'],
            'items.*.key' => ['required', 'string', 'max:500'],
            'items.*.item' => ['nullable', 'string', 'exists:ppe_items,public_id,deleted_at,NULL'],
            'items.*.colour' => ['nullable', 'string', 'max:30'],
            'reasons' => ['sometimes', 'array', 'max:500'],
            'reasons.*.key' => ['required', 'string', 'max:500'],
            'reasons.*.reason' => ['nullable', 'string', 'exists:ppe_reasons,public_id,deleted_at,NULL'],
            'first_reason' => ['sometimes', 'nullable', 'string', 'exists:ppe_reasons,public_id,deleted_at,NULL'],
            'again_reason' => ['sometimes', 'nullable', 'string', 'exists:ppe_reasons,public_id,deleted_at,NULL'],
            'default_deduction' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999.99', 'decimal:0,2'],
        ];
        foreach ($fields as $field) {
            $rules["mapping.{$field}"] = ['nullable', 'integer', 'min:0', 'max:500'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['project.required' => 'Choose the project the PPE was given on.'];
    }

    public function project(): ?Project
    {
        $id = $this->input('project');

        return is_string($id) && $id !== '' ? ($this->project ??= Project::query()->where('public_id', $id)->first()) : null;
    }

    /** @return array<string, int|null>|null */
    public function mapping(): ?array
    {
        if (! is_array($this->input('mapping'))) {
            return null;
        }
        $mapping = [];
        foreach (PpeRegisterField::cases() as $field) {
            $value = $this->input("mapping.{$field->value}");
            $mapping[$field->value] = $value === null ? null : (int) $value;
        }

        return $mapping;
    }

    /** @return Choices */
    public function choices(): array
    {
        $choices = [];

        /** @var list<array{key: string, item?: string|null, colour?: string|null}> $items */
        $items = $this->validated('items') ?? [];
        if ($items !== []) {
            $ids = PpeItem::query()->whereIn('public_id', array_filter(array_column($items, 'item')))->pluck('id', 'public_id');
            foreach ($items as $i) {
                $itemId = isset($i['item']) ? ($ids[$i['item']] ?? null) : null;
                $choices['items'][PpeRegisterAnalyzer::key($i['key'])] = [
                    'item_id' => $itemId,
                    'colour' => $itemId === null || ($i['colour'] ?? '') === '' ? null : $i['colour'],
                ];
            }
        }

        /** @var list<array{key: string, reason?: string|null}> $reasons */
        $reasons = $this->validated('reasons') ?? [];
        $reasonIds = PpeReason::query()->pluck('id', 'public_id');
        foreach ($reasons as $r) {
            $choices['reasons'][PpeRegisterAnalyzer::key($r['key'])] = isset($r['reason']) ? ($reasonIds[$r['reason']] ?? null) : null;
        }
        foreach (['first_reason' => 'first_reason_id', 'again_reason' => 'again_reason_id'] as $input => $key) {
            if ($this->has($input)) {
                $value = $this->validated($input);
                $choices[$key] = is_string($value) ? ($reasonIds[$value] ?? null) : null;
            }
        }
        $deduction = $this->validated('default_deduction');
        $choices['default_deduction'] = $deduction === null ? null : round((float) $deduction, 2);

        return $choices;
    }
}
