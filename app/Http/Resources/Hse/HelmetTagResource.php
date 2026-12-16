<?php

declare(strict_types=1);

namespace App\Http\Resources\Hse;

use App\Models\HelmetTag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property HelmetTag $resource */
final class HelmetTagResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return self::summary($this->resource);
    }

    /** @return array<string, mixed> */
    public static function summary(HelmetTag $tag): array
    {
        return [
            'code' => $tag->tag_code,
            'status' => $tag->status->value,
            'scan_url' => rtrim((string) config('induction.qr_base_url'), '/').'/'.$tag->tag_code,
            'issued_at' => $tag->issued_at?->toIso8601String(),
            'printed_at' => $tag->printed_at?->toIso8601String(),
            'revoked_at' => $tag->revoked_at?->toIso8601String(),
        ];
    }
}
