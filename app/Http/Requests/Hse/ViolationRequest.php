<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

use App\Enums\WarningLevel;
use Illuminate\Validation\Rule;

/** One HSE violation of one worker. The warning level defaults to the violation type's. */
final class ViolationRequest extends HseRecordRequest
{
    protected function permission(): string
    {
        return $this->isUpdate() ? 'safety.violations.edit' : 'safety.violations.add';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'violation_type' => [$this->required(), 'string', self::lookup('violation_types')],
            'occurred_on' => [$this->required(), ...self::pastDate()],
            'warning_level' => ['sometimes', 'nullable', Rule::enum(WarningLevel::class)],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'action_taken' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'reported_by' => ['sometimes', 'nullable', 'string', 'max:150'],
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();
        $data = self::cleanText($data, ['description', 'action_taken', 'reported_by']);

        return self::resolveLookups($data, ['violation_type' => ['violation_types', 'violation_type_id']]);
    }
}
