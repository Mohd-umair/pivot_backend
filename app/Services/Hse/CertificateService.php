<?php

declare(strict_types=1);

namespace App\Services\Hse;

use App\Models\CertificateType;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use Carbon\CarbonImmutable;

/**
 * Third-party certificates (Rigger, Fire marshal...). The expiry date comes
 * from the type's validity_months when the user leaves it empty, and can
 * always be typed in instead (the certificate itself is the truth).
 *
 * @phpstan-type CertificateData array{certificate_type_id: int, certificate_no?: string|null, provider?: string|null, issued_on?: string|null, expires_on?: string|null}
 */
final readonly class CertificateService
{
    public function derivedExpiry(CertificateType $type, ?string $issuedOn): ?string
    {
        if ($type->validity_months === null || $issuedOn === null || $issuedOn === '') {
            return null;
        }

        return CarbonImmutable::parse($issuedOn)->addMonthsNoOverflow($type->validity_months)->toDateString();
    }

    /** @param CertificateData $data */
    public function add(Employee $employee, array $data): EmployeeCertificate
    {
        return EmployeeCertificate::query()->create([
            ...$this->withExpiry($data),
            'employee_id' => $employee->id,
        ]);
    }

    /** @param array<string, mixed> $data validated subset of CertificateData */
    public function update(EmployeeCertificate $certificate, array $data): EmployeeCertificate
    {
        $expirySent = array_key_exists('expires_on', $data);
        $expiryTyped = $expirySent && $data['expires_on'] !== null && $data['expires_on'] !== '';
        $dependsChanged = array_key_exists('issued_on', $data) || array_key_exists('certificate_type_id', $data);

        // A typed expiry always wins. Otherwise re-derive when the caller cleared
        // the expiry or changed the issue date or the type it is derived from.
        if (! $expiryTyped && ($expirySent || $dependsChanged)) {
            $issued = array_key_exists('issued_on', $data)
                ? $data['issued_on']
                : $certificate->issued_on?->toDateString();
            $data = $this->withExpiry([
                ...$data,
                'certificate_type_id' => $data['certificate_type_id'] ?? $certificate->certificate_type_id,
                'issued_on' => $issued,
                'expires_on' => null,
            ]);
        }
        $certificate->update($data);

        return $certificate;
    }

    public function delete(EmployeeCertificate $certificate): void
    {
        $certificate->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withExpiry(array $data): array
    {
        $expires = $data['expires_on'] ?? null;
        if ($expires === null || $expires === '') {
            $type = CertificateType::withTrashed()->find((int) $data['certificate_type_id']);
            $issued = $data['issued_on'] ?? null;
            $data['expires_on'] = $type === null ? null : $this->derivedExpiry($type, is_string($issued) ? $issued : null);
        }

        return $data;
    }
}
