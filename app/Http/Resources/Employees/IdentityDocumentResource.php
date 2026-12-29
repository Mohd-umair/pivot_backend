<?php

declare(strict_types=1);

namespace App\Http\Resources\Employees;

use App\Http\Resources\FileResource;
use App\Models\EmployeeIdentityDocument;
use App\Services\Compliance\ComplianceWindow;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Always masked ("***********5671"). The full number is only returned by the
 * reveal endpoint, which needs employees.documents.reveal and writes sensitive_access_logs.
 *
 * @property EmployeeIdentityDocument $resource
 */
final class IdentityDocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $this->resource;
        $expiry = $d->expiry_date === null ? null : CarbonImmutable::parse($d->expiry_date);

        return [
            'id' => $d->public_id,
            'doc_type' => $d->doc_type->value,
            'number_masked' => $d->maskedNumber(),
            'provider' => $d->provider,
            'issue_date' => $d->issue_date?->toDateString(),
            'expiry_date' => $expiry?->toDateString(),
            'expiry_status' => $expiry === null ? null : app(ComplianceWindow::class)->status($expiry)->value,
            'has_file' => $d->file_id !== null || $d->back_file_id !== null,
            // Front side (or the only copy). A passport needs front and back.
            'has_front_file' => $d->file_id !== null,
            // Metadata of the scanned copy; downloading it needs employees.documents.reveal and is logged.
            'file' => $this->whenLoaded('file', fn () => FileResource::brief($d->file)),
            // Back side (passport only); `file` is the front or the only copy.
            'has_back_file' => $d->back_file_id !== null,
            'back_file' => $this->whenLoaded('backFile', fn () => FileResource::brief($d->backFile)),
            'updated_at' => $d->updated_at?->toIso8601String(),
        ];
    }
}
