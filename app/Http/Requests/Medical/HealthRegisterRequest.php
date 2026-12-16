<?php

declare(strict_types=1);

namespace App\Http\Requests\Medical;

/** Open or change the employee's health register (one per employee). */
final class HealthRegisterRequest extends MedicalRecordRequest
{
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
