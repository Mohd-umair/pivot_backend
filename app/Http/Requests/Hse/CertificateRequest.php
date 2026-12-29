<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

use Illuminate\Validation\Rule;

/**
 * One third-party certificate of one worker. Leave expires_on empty to derive
 * it from the certificate type's validity.
 */
final class CertificateRequest extends HseRecordRequest
{
    protected function permission(): string
    {
        return $this->isUpdate() ? 'safety.certificates.edit' : 'safety.certificates.add';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'certificate_type' => [$this->required(), 'string', self::lookup('certificate_types')],
            'certificate_no' => ['sometimes', 'nullable', 'string', 'max:100'],
            'provider' => ['sometimes', 'nullable', 'string', 'max:150'],
            'issued_on' => ['sometimes', 'nullable', ...self::pastDate()],
            'expires_on' => [
                'sometimes', 'nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01',
                Rule::when($this->filled('issued_on'), 'after_or_equal:issued_on'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();
        $data = self::cleanText($data, ['certificate_no', 'provider']);

        return self::resolveLookups($data, ['certificate_type' => ['certificate_types', 'certificate_type_id']]);
    }
}
