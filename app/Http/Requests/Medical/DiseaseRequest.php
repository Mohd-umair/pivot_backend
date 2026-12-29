<?php

declare(strict_types=1);

namespace App\Http\Requests\Medical;

use App\Http\Requests\Hse\HseRecordRequest;

/** One chronic or occupational disease of a worker (type from the disease_types lookup). */
final class DiseaseRequest extends HseRecordRequest
{
    protected function permission(): string
    {
        return $this->isUpdate() ? 'medical.diseases.edit' : 'medical.diseases.add';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'disease_type' => [$this->required(), 'string', self::lookup('disease_types')],
            'diagnosed_on' => ['sometimes', 'nullable', ...self::pastDate()],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();
        $data = self::cleanText($data, ['notes']);

        return self::resolveLookups($data, ['disease_type' => ['disease_types', 'disease_type_id']]);
    }
}
