<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

use App\Enums\InductionType;
use Illuminate\Validation\Rule;

/** One induction of one worker. next_refresher_due is never accepted: the app computes it. */
final class InductionRequest extends HseRecordRequest
{
    protected function permission(): string
    {
        return $this->isUpdate() ? 'safety.inductions.edit' : 'safety.inductions.add';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'induction_type' => [$this->required(), Rule::enum(InductionType::class)],
            'conducted_on' => [$this->required(), ...self::pastDate()],
            'conducted_by' => ['sometimes', 'nullable', 'string', 'max:150'],
            'next_refresher_due' => ['prohibited'],
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();

        return self::cleanText($data, ['conducted_by']);
    }
}
