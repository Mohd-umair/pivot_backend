<?php

declare(strict_types=1);

namespace App\Services\Ppe;

use App\Exceptions\DomainRuleViolation;
use App\Models\PpeKit;
use App\Models\PpeKitItem;
use App\Models\PpeItemVariant;
use Illuminate\Support\Facades\DB;

/**
 * Standard PPE kits. Lines are replaced as a whole on every change, in the
 * order sent; the same item and colour / size twice is one line with the
 * quantities added.
 *
 * @phpstan-type KitLine array{ppe_item_id: int, ppe_item_variant_id: int|null, qty: int}
 * @phpstan-type KitData array{name?: string, sort_order?: int, is_active?: bool, items?: list<KitLine>}
 */
final readonly class PpeKitService
{
    private const array FIELDS = ['name', 'sort_order', 'is_active'];

    /** @param KitData $data */
    public function create(array $data): PpeKit
    {
        return DB::transaction(function () use ($data): PpeKit {
            $values = array_intersect_key($data, array_flip(self::FIELDS));
            $values['sort_order'] ??= ((int) PpeKit::withTrashed()->max('sort_order')) + 10;
            $kit = PpeKit::query()->create($values);
            $this->replaceLines($kit, $data['items'] ?? []);

            return $kit;
        });
    }

    /** @param KitData $data */
    public function update(PpeKit $kit, array $data): PpeKit
    {
        return DB::transaction(function () use ($kit, $data): PpeKit {
            $kit->update(array_intersect_key($data, array_flip(self::FIELDS)));
            if (isset($data['items'])) {
                $this->replaceLines($kit, $data['items']);
            }

            return $kit;
        });
    }

    /** @param list<KitLine> $lines */
    private function replaceLines(PpeKit $kit, array $lines): void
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

        $kit->items()->get()->each(fn (PpeKitItem $old) => $old->delete());
        foreach (array_values($merged) as $i => $line) {
            $kit->items()->create([...$line, 'sort_order' => ($i + 1) * 10]);
        }
    }
}
