<?php

declare(strict_types=1);

namespace App\Imports\Ppe;

use App\Enums\PpeCategory;
use App\Models\Employee;
use App\Models\PpeItem;
use App\Models\PpeItemVariant;
use App\Models\PpeReason;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cleans the rows of an old site PPE register (one row per item given, like
 * form PR-029-01-F02) into lines ready to save, and lists the rows that cannot
 * be used with the reason. Reads only: nothing is saved here.
 *
 * - Workers are found by employee no (Tally No), on any project of the company.
 * - Each different PPE description in the file is matched to an item and
 *   colour (suggested, the user can change it); the colour / size variant is
 *   then picked per row from the size.
 * - Each different reason text is matched to a reason. A row without a reason
 *   gets "first time" (the worker's first row for that item in the file) or
 *   "again" (the later ones), both chosen by the user.
 * - Deduction: an amount, or a yes-word (YES, DEDUCTION) that takes the
 *   reason's usual amount, else the amount the user typed for such rows.
 *   Any other text in that column (CHECK TALLY NO) goes to the remarks.
 * - A row the app already has (same worker, item and date) is skipped.
 *
 * @phpstan-type Line array{row: int, employee_id: int, employee_no: string, name: string, issued_on: string, item_id: int, variant_id: int|null, size: string|null, qty: int, reason_id: int, deduction: float|null, remarks: string|null}
 * @phpstan-type RowError array{row: int, column: string|null, message: string, data: array<string, string>}
 * @phpstan-type Description array{key: string, text: string, rows: int, item_id: int|null, colour: string|null}
 * @phpstan-type ReasonText array{key: string, text: string, rows: int, reason_id: int|null}
 * @phpstan-type Choices array{items?: array<string, array{item_id: int|null, colour: string|null}>, reasons?: array<string, int|null>, first_reason_id?: int|null, again_reason_id?: int|null, default_deduction?: float|null}
 * @phpstan-type Result array{lines: list<Line>, errors: list<RowError>, descriptions: list<Description>, reason_texts: list<ReasonText>, already_in_app: int, first_reason_id: int|null, again_reason_id: int|null}
 */
final class PpeRegisterAnalyzer
{
    public const int MAX_QTY = 20;

    private const array YES = ['yes', 'y', 'deduct', 'deduction', 'deductions', 'deducted'];

    private const array NO = ['no', 'n', '-', '0', 'nil', 'none'];

    /** @var Collection<int, PpeItem>|null */
    private ?Collection $items = null;

    /**
     * @param  array<int, list<string>>  $rows  1-based row number => cells
     * @param  array<string, int|null>  $mapping  field => 0-based column (null = not in the file)
     * @param  Choices  $choices
     * @return Result
     */
    public function analyse(array $rows, int $headerRow, array $mapping, int $companyId, array $choices, CarbonImmutable $today): array
    {
        $read = function (array $cells, PpeRegisterField $field) use ($mapping): string {
            $column = $mapping[$field->value] ?? null;

            return $column === null ? '' : ($cells[$column] ?? '');
        };

        // 1. The mapped cells of every row, and the different descriptions and reasons.
        $data = [];
        $descriptions = [];
        $reasonTexts = [];
        foreach ($rows as $no => $cells) {
            if ($no <= $headerRow) {
                continue;
            }
            $row = [];
            foreach (PpeRegisterField::cases() as $field) {
                $row[$field->value] = $read($cells, $field);
            }
            if ($row['employee_no'] === '' && $row['item'] === '' && $row['issued_on'] === '') {
                continue; // a note or a total under the table
            }
            $data[$no] = $row;
            if ($row['item'] !== '') {
                $key = self::key($row['item']);
                $descriptions[$key] ??= ['key' => $key, 'text' => $row['item'], 'rows' => 0];
                $descriptions[$key]['rows']++;
            }
            if ($row['reason'] !== '') {
                $key = self::key($row['reason']);
                $reasonTexts[$key] ??= ['key' => $key, 'text' => $row['reason'], 'rows' => 0];
                $reasonTexts[$key]['rows']++;
            }
        }

        // 2. What each description and reason text means: the user's choice, else a suggestion.
        foreach ($descriptions as $key => $d) {
            $chosen = $choices['items'][$key] ?? null;
            $descriptions[$key] += $chosen ?? $this->suggestItem($d['text']);
        }
        $reasons = PpeReason::query()->orderBy('sort_order')->orderBy('id')->get()->keyBy('id');
        $reasonNames = $reasons->map(fn (PpeReason $r): string => $r->name)->all();
        foreach ($reasonTexts as $key => $r) {
            $reasonTexts[$key]['reason_id'] = array_key_exists($key, $choices['reasons'] ?? [])
                ? $choices['reasons'][$key]
                : self::intOrNull(TextMatch::best(self::withoutBrackets($r['text']), $reasonNames, 0.3));
        }
        $firstReason = array_key_exists('first_reason_id', $choices) ? $choices['first_reason_id'] : self::intOrNull(TextMatch::best('First issue', $reasonNames));
        $againReason = array_key_exists('again_reason_id', $choices) ? $choices['again_reason_id'] : self::intOrNull(TextMatch::best('Replacement after normal use', $reasonNames));

        // 3. Workers by employee no.
        $employees = $this->employees($companyId, array_map(fn (array $r): string => self::employeeNo($r['employee_no']), $data));

        // 4. Check each row.
        $errors = [];
        $candidates = [];
        foreach ($data as $no => $row) {
            $fail = function (string $column, string $message) use (&$errors, $no, $row): void {
                $errors[] = ['row' => $no, 'column' => $column, 'message' => $message, 'data' => array_filter($row, fn (string $v): bool => $v !== '')];
            };

            $employeeNo = self::employeeNo($row['employee_no']);
            if ($employeeNo === '') {
                $fail('employee_no', 'No employee number (Tally No).');

                continue;
            }
            $employee = $employees[$employeeNo] ?? null;
            if ($employee === null) {
                $fail('employee_no', "Employee no {$employeeNo} is not in the app.");

                continue;
            }

            $date = RegisterDate::parse($row['issued_on']);
            if ($date === null) {
                $fail('issued_on', $row['issued_on'] === '' ? 'No date issued.' : "\"{$row['issued_on']}\" is not a date (use day.month.year, like 08.11.2025).");

                continue;
            }
            if ($date->toDateString() > $today->toDateString()) {
                $fail('issued_on', 'The date '.$date->format('d.m.Y').' is in the future.');

                continue;
            }

            if ($row['item'] === '') {
                $fail('item', 'No PPE description.');

                continue;
            }
            $description = $descriptions[self::key($row['item'])];
            $item = $description['item_id'] === null ? null : $this->items()->get($description['item_id']);
            if ($item === null) {
                $fail('item', "\"{$row['item']}\" is not matched to a PPE item. Choose the item for it under PPE in the file.");

                continue;
            }

            $qtyText = $row['qty'] === '' ? '1' : preg_replace('/\.0+$/', '', $row['qty']);
            if (! ctype_digit((string) $qtyText) || (int) $qtyText < 1 || (int) $qtyText > self::MAX_QTY) {
                $fail('qty', "Quantity \"{$row['qty']}\" must be a number from 1 to ".self::MAX_QTY.'.');

                continue;
            }

            $reasonId = null;
            if ($row['reason'] !== '') {
                $reasonId = $reasonTexts[self::key($row['reason'])]['reason_id'];
                if ($reasonId === null || ! $reasons->has($reasonId)) {
                    $fail('reason', "The reason \"{$row['reason']}\" is not matched. Choose a reason for it under Reasons in the file.");

                    continue;
                }
            }

            $size = self::size($row['size']);
            $candidates[] = [
                'row' => $no,
                'employee_id' => $employee['id'],
                'employee_no' => $employeeNo,
                'name' => $employee['name'],
                'issued_on' => $date->toDateString(),
                'item_id' => $item->id,
                'variant_id' => $this->variant($item, $description['colour'], $size)?->id,
                'size' => $size,
                'qty' => (int) $qtyText,
                'reason_id' => $reasonId,
                'deduction_text' => trim($row['deduction']),
                'remarks' => $row['remarks'] === '' ? null : mb_substr($row['remarks'], 0, 255),
                'cells' => $row,
            ];
        }

        // 5. Rows without a reason: the first time for the worker and item, or again.
        usort($candidates, fn (array $a, array $b): int => [$a['issued_on'], $a['row']] <=> [$b['issued_on'], $b['row']]);
        $seen = [];
        $lines = [];
        foreach ($candidates as $c) {
            $pair = $c['employee_id'].'|'.$c['item_id'];
            $reasonId = $c['reason_id'] ?? (isset($seen[$pair]) ? $againReason : $firstReason);
            $seen[$pair] = true;
            $fail = function (string $column, string $message) use (&$errors, $c): void {
                $errors[] = ['row' => $c['row'], 'column' => $column, 'message' => $message, 'data' => array_filter($c['cells'], fn (string $v): bool => $v !== '')];
            };
            if ($reasonId === null || ! $reasons->has($reasonId)) {
                $fail('reason', 'No reason: choose the reasons for rows without one.');

                continue;
            }

            // 6. The deduction.
            $deduction = null;
            $remarks = $c['remarks'];
            $text = $c['deduction_text'];
            $plain = strtolower(trim($text, " .\t"));
            if ($text === '' || in_array($plain, self::NO, true)) {
                $deduction = null;
            } elseif (is_numeric(str_replace(',', '', $text))) {
                $amount = round((float) str_replace(',', '', $text), 2);
                if ($amount < 0 || $amount > 99999.99) {
                    $fail('deduction', "The deduction \"{$text}\" must be an amount from 0 to 99999.99.");

                    continue;
                }
                $deduction = $amount > 0 ? $amount : null;
            } elseif (in_array($plain, self::YES, true)) {
                /** @var PpeReason $reason */
                $reason = $reasons->get($reasonId);
                $deduction = $reason->deduction_amount !== null ? (float) $reason->deduction_amount : ($choices['default_deduction'] ?? null);
                if ($deduction === null) {
                    $fail('deduction', 'The worker pays, but the file has no amount. Type the amount under "Deduction when the file has no amount".');

                    continue;
                }
            } else {
                $remarks = mb_substr(implode('; ', array_filter([$remarks, $text])), 0, 255);
            }

            unset($c['deduction_text'], $c['cells']);
            $lines[] = [...$c, 'reason_id' => $reasonId, 'deduction' => $deduction, 'remarks' => $remarks];
        }

        // 7. Rows the app already has (same worker, item and date) are left out.
        $existing = $this->existing($lines);
        $before = count($lines);
        $lines = array_values(array_filter($lines, fn (array $l): bool => ! isset($existing[$l['employee_id'].'|'.$l['item_id'].'|'.$l['issued_on']])));

        usort($lines, fn (array $a, array $b): int => $a['row'] <=> $b['row']);
        usort($errors, fn (array $a, array $b): int => $a['row'] <=> $b['row']);

        return [
            'lines' => $lines,
            'errors' => $errors,
            'descriptions' => array_values($descriptions),
            'reason_texts' => array_values($reasonTexts),
            'already_in_app' => $before - count($lines),
            'first_reason_id' => $firstReason,
            'again_reason_id' => $againReason,
        ];
    }

    /** The text as a key: lower case, single spaces. */
    public static function key(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? ''));
    }

    /** @return Collection<int, PpeItem> items with their variants, deleted ones left out */
    public function items(): Collection
    {
        return $this->items ??= PpeItem::query()->with('variants')->orderBy('sort_order')->orderBy('name')->get()->keyBy('id');
    }

    /**
     * Item and colour for a site description: "Safety Helmet (Yellow)" => Safety helmet, Yellow.
     *
     * @return array{item_id: int|null, colour: string|null}
     */
    private function suggestItem(string $text): array
    {
        [$name, $detail] = TextMatch::splitBrackets($text);
        $names = $this->items()->map(fn (PpeItem $i): string => $i->name)->all();
        $itemId = self::intOrNull(TextMatch::best($name, $names)) ?? self::intOrNull(TextMatch::best($text, $names));
        if ($itemId === null) {
            return ['item_id' => null, 'colour' => null];
        }

        $colours = $this->colours($this->items()->get($itemId));
        $colour = $detail === null ? null : TextMatch::best($detail, array_combine($colours, $colours));

        return ['item_id' => $itemId, 'colour' => is_string($colour) ? $colour : null];
    }

    /** @return list<string> the item's colours, in first-seen order */
    public function colours(?PpeItem $item): array
    {
        if ($item === null) {
            return [];
        }

        return array_values(array_unique(array_filter($item->variants->pluck('colour')->all(), fn (mixed $c): bool => is_string($c) && $c !== '')));
    }

    /**
     * The colour / size variant for a row: the item's variants of that colour,
     * narrowed by size; when several are left (labour, staff, engineer), the
     * one for anyone, else labour, else the first.
     */
    private function variant(PpeItem $item, ?string $colour, ?string $size): ?PpeItemVariant
    {
        $variants = $item->variants->filter(fn (PpeItemVariant $v): bool => $colour === null || mb_strtolower((string) $v->colour) === mb_strtolower($colour));
        if ($variants->isEmpty()) {
            return null;
        }

        $sized = $size === null ? collect() : $variants->filter(fn (PpeItemVariant $v): bool => $v->size !== null && strtoupper($v->size) === $size);
        if ($sized->isNotEmpty()) {
            $variants = $sized;
        } else {
            $variants = $variants->filter(fn (PpeItemVariant $v): bool => $v->size === null);
            if ($variants->isEmpty()) {
                return null; // only other sizes: keep the size on the line, no variant
            }
        }

        $order = static fn (PpeItemVariant $v): int => match ($v->category) {
            null => 0,
            PpeCategory::Labour => 1,
            default => 2,
        };

        return $variants->sortBy(fn (PpeItemVariant $v): array => [$order($v), $v->id])->first();
    }

    /**
     * @param  array<int, string>  $numbers
     * @return array<string, array{id: int, name: string}>
     */
    private function employees(int $companyId, array $numbers): array
    {
        $found = [];
        foreach (array_chunk(array_values(array_unique(array_filter($numbers))), 1000) as $chunk) {
            Employee::query()->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->whereNull('deleted_at')
                ->whereIn('employee_no', $chunk)
                ->get(['id', 'employee_no', 'full_name'])
                ->each(function (Employee $e) use (&$found): void {
                    $found[(string) $e->employee_no] = ['id' => $e->id, 'name' => (string) $e->full_name];
                });
        }

        return $found;
    }

    /**
     * Worker + item + date the app already has.
     *
     * @param  list<array{employee_id: int, item_id: int, issued_on: string}>  $lines
     * @return array<string, true>
     */
    private function existing(array $lines): array
    {
        if ($lines === []) {
            return [];
        }
        $dates = array_column($lines, 'issued_on');
        $found = [];
        foreach (array_chunk(array_values(array_unique(array_column($lines, 'employee_id'))), 1000) as $chunk) {
            DB::table('ppe_issue_items as l')
                ->join('ppe_issues as i', 'i.id', '=', 'l.ppe_issue_id')
                ->whereNull('l.deleted_at')
                ->whereNull('i.deleted_at')
                ->whereIn('i.employee_id', $chunk)
                ->whereBetween('i.issued_on', [min($dates), max($dates).' 23:59:59'])
                ->select('i.employee_id', 'l.ppe_item_id', 'i.issued_on')
                ->get()
                ->each(function (object $r) use (&$found): void {
                    $found[$r->employee_id.'|'.$r->ppe_item_id.'|'.substr((string) $r->issued_on, 0, 10)] = true;
                });
        }

        return $found;
    }

    /** "29193.0" or " 29193 " => "29193". */
    private static function employeeNo(string $text): string
    {
        return (string) preg_replace('/\.0+$/', '', trim($text));
    }

    /** "xxxl" => "3XL", "-" => null, 42 => "42". */
    private static function size(string $text): ?string
    {
        $size = strtoupper(str_replace(' ', '', trim($text)));
        if ($size === '' || $size === '-' || $size === 'NA' || $size === 'N/A') {
            return null;
        }
        $size = (string) preg_replace('/\.0+$/', '', $size);
        if (preg_match('/^(X{3,6})L$/', $size, $m) === 1) {
            $size = strlen($m[1]).'XL';
        }

        return mb_substr($size, 0, 20);
    }

    /** "Damage (for Deductions)" => "Damage": the brackets are a site note. */
    private static function withoutBrackets(string $text): string
    {
        [$name, $detail] = TextMatch::splitBrackets($text);
        $note = $detail === null ? '' : ' '.preg_replace('/\b(for|without|with)?\s*deductions?\b/i', '', $detail);

        return trim($name.$note);
    }

    private static function intOrNull(int|string|null $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
