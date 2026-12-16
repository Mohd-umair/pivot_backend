<?php

declare(strict_types=1);

namespace App\Http\Resources\Hse;

use App\Http\Resources\FileResource;
use App\Models\EmployeeCertificate;
use App\Services\Compliance\ComplianceWindow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A certificate with its status: null when it never expires. `is_current` is
 * false when a newer certificate of the same type replaced it (set by the
 * caller; the employee tab greys those out).
 *
 * @property EmployeeCertificate $resource
 */
final class CertificateResource extends JsonResource
{
    public bool $current = true;

    /** @var bool include the worker (register page) */
    public bool $withEmployee = false;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $c = $this->resource;
        $status = $c->expires_on === null ? null : app(ComplianceWindow::class)->status($c->expires_on->toImmutable());

        return [
            'id' => $c->public_id,
            'certificate_type' => HseRefs::lookup($c->certificateType),
            'certificate_no' => $c->certificate_no,
            'provider' => $c->provider,
            'issued_on' => $c->issued_on?->toDateString(),
            'expires_on' => $c->expires_on?->toDateString(),
            'status' => $status?->value,
            'is_current' => $this->current,
            'has_file' => $c->file_id !== null,
            'file' => $this->whenLoaded('file', fn () => FileResource::brief($c->file)),
            'employee' => $this->when($this->withEmployee, fn () => [
                ...(HseRefs::employee($c->employee) ?? []),
                'project' => HseRefs::project($c->employee?->currentProject),
            ]),
        ];
    }
}
