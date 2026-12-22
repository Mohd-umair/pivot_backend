<?php

declare(strict_types=1);

namespace App\Imports\Ppe;

use App\Imports\Employees\ImportField;

/** The columns of an old site PPE register an Excel column can be mapped to on the import screen. */
enum PpeRegisterField: string
{
    case EmployeeNo = 'employee_no';
    case Name = 'name';
    case IssuedOn = 'issued_on';
    case Item = 'item';
    case Qty = 'qty';
    case Size = 'size';
    case Deduction = 'deduction';
    case Reason = 'reason';
    case Remarks = 'remarks';

    public function label(): string
    {
        return match ($this) {
            self::EmployeeNo => 'Employee no (Tally No)',
            self::Name => 'Name',
            self::IssuedOn => 'Date issued',
            self::Item => 'PPE description',
            self::Qty => 'Quantity',
            self::Size => 'Size',
            self::Deduction => 'Deduction',
            self::Reason => 'Reason',
            self::Remarks => 'Remarks',
        };
    }

    /** Must be mapped before a preview can be imported. */
    public function required(): bool
    {
        return in_array($this, [self::EmployeeNo, self::IssuedOn, self::Item], true);
    }

    /** @return list<string> normalised header texts that map to this field automatically */
    public function synonyms(): array
    {
        return match ($this) {
            self::EmployeeNo => ['tally no', 'emp tally no', 'tally', 'employee no', 'emp no', 'employee id', 'emp id', 'id no', 'staff no'],
            self::Name => ['name', 'emp name', 'employee name', 'worker name'],
            self::IssuedOn => ['date issued', 'date of issue', 'issue date', 'issued on', 'date'],
            self::Item => ['ppe description', 'ppe', 'description', 'ppe item', 'item', 'item name'],
            self::Qty => ['qty', 'quantity', 'issued qty', 'nos'],
            self::Size => ['size'],
            self::Deduction => ['deductions', 'deduction', 'deduct', 'deduction aed', 'amount'],
            self::Reason => ['reason', 'reason for issue'],
            self::Remarks => ['remarks', 'remark', 'notes', 'note'],
        };
    }

    /**
     * Suggested mapping: field => 0-based column index (null = not in the file).
     *
     * @param  array<int, string>  $headers
     * @return array<string, int|null>
     */
    public static function suggest(array $headers): array
    {
        $normalized = array_map(ImportField::normalizeHeader(...), $headers);
        $mapping = [];
        $used = [];
        foreach (self::cases() as $field) {
            $mapping[$field->value] = null;
            foreach ($field->synonyms() as $synonym) {
                $index = array_search($synonym, $normalized, true);
                if ($index !== false && ! in_array($index, $used, true)) {
                    $mapping[$field->value] = (int) $index;
                    $used[] = $index;
                    break;
                }
            }
        }

        return $mapping;
    }
}
