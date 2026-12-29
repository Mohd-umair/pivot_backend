<?php

declare(strict_types=1);

namespace App\Http\Requests\Medical;

use App\Http\Requests\Hse\HseRecordRequest;

/** Open or change the employee's health register (one per employee). */
final class HealthRegisterRequest extends HseRecordRequest
{
    protected function permission(): string
    {
        return 'medical.register.edit';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'opened_on' => ['required', ...self::pastDate()],
            'kept_by' => ['sometimes', 'nullable', 'string', 'max:150'],
        ];
    }

    /** @return array{opened_on: string, kept_by?: string|null} */
    public function payload(): array
    {
        /** @var array{opened_on: string, kept_by?: string|null} $data */
        $data = self::cleanText($this->validated(), ['kept_by']);

        return $data;
    }
}
