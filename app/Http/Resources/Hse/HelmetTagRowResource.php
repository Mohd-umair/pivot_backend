<?php

declare(strict_types=1);

namespace App\Http\Resources\Hse;

use App\Http\Resources\Employees\EmployeeListResource;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the QR & Stickers page: the employee grid row plus what the
 * signed-in user may do with this worker's tag.
 *
 * @property Employee $resource
 */
final class HelmetTagRowResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = (new EmployeeListResource($this->resource))->resolve($request);
        $user = $request->user();

        return [
            ...$row,
            'abilities' => [
                ...$row['abilities'],
                'qr_add' => $user?->can('issueQr', $this->resource) ?? false,
                'qr_delete' => $user?->can('revokeQr', $this->resource) ?? false,
                'qr_print' => $user?->can('printQr', $this->resource) ?? false,
            ],
        ];
    }
}
