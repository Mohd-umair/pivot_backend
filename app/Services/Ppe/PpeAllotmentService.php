<?php

declare(strict_types=1);

namespace App\Services\Ppe;

use App\Exceptions\DomainRuleViolation;
use App\Models\PpeAllotment;
use App\Models\PpeAllotmentItem;
use App\Models\PpeItemVariant;
use Illuminate\Support\Facades\DB;

/**
 * PPE the central store sends to a project. Lines are replaced as a whole on
 * every change (the old ones are soft-deleted, so the history stays); the
 * same item and colour / size twice is one line with the quantities added.
 *
 * @phpstan-type AllotmentLine array{ppe_item_id: int, ppe_item_variant_id: int|null, qty: int}
 * @phpstan-type AllotmentData array{project_id?: int, allotted_on?: string, reference?: string|null, remarks?: string|null, items?: list<AllotmentLine>}
 */
final readonly class PpeAllotmentService
{
    private const array FIELDS = ['project_id', 'allotted_on', 'reference', 'remarks'];

    /** @param AllotmentData $data */
    public function create(array $data): PpeAllotment
    {
        return DB::transaction(function () use ($data): PpeAllotment {
            $allotment = PpeAllotment::query()->create(array_intersect_key($data, array_flip(self::FIELDS)));
            $this->replaceLines($allotment, $data['items'] ?? []);

            return $allotment;
        });
    }

    /** @param AllotmentData $data */
    public function update(PpeAllotment $allotment, array $data): PpeAllotment
    {
        return DB::transaction(function () use ($allotment, $data): PpeAllotment {
            $allotment->update(array_intersect_key($data, array_flip(self::FIELDS)));
            if (isset($data['items'])) {
                $this->replaceLines($allotment, $data['items']);
            }

            return $allotment;
        });
    }

    public function delete(PpeAllotment $allotment): void
    {
        $allotment->delete(); // lines stay with their (deleted) allotment
    }

    /** @param list<AllotmentLine> $lines */
    private function replaceLines(PpeAllotment $allotment, array $lines): void
    {
        $variants = PpeItemVariant::withTrashed()
            ->whereIn('id', array_filter(array_column($lines, 'ppe_item_variant_id')))
            ->pluck('ppe_item_id', 'id');

        $merged = [];
        foreach ($lines as $line) {
            $variantId = $line['ppe_item_variant_id'];
            if ($variantId !== null && ($variants[$variantId] ?? null) !== $line['ppe_item_id']) {
                throw new DomainRuleViolation('A chosen colour or size does not belong to its item.');
            }
            $key = $line['ppe_item_id'].'|'.($variantId ?? '');
            $merged[$key] ??= [...$line, 'qty' => 0];
            $merged[$key]['qty'] += $line['qty'];
        }

        $allotment->items()->get()->each(fn (PpeAllotmentItem $old) => $old->delete());
        foreach ($merged as $line) {
            $allotment->items()->create($line);
        }
    }
}
