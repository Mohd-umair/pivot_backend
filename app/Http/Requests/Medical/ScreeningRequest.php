<?php

declare(strict_types=1);

namespace App\Http\Requests\Medical;

use App\Enums\ScreeningResult;
use App\Enums\ScreeningType;
use App\Http\Requests\Hse\HseRecordRequest;
use Illuminate\Validation\Rule;

/** One medical screening: pre-employment, post-induction or site surveillance. */
final class ScreeningRequest extends HseRecordRequest
{
    protected function permission(): string
    {
        return $this->isUpdate() ? 'medical.screenings.edit' : 'medical.screenings.add';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'screening_type' => [$this->required(), Rule::enum(ScreeningType::class)],
            'screened_on' => [$this->required(), ...self::pastDate()],
            'result' => [$this->required(), Rule::enum(ScreeningResult::class)],
            'observations' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'screened_by' => ['sometimes', 'nullable', 'string', 'max:150'],
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();

        return self::cleanText($data, ['observations', 'screened_by']);
    }
}
