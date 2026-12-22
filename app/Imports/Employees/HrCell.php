<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\RichText\RichText;

/**
 * What a person sees in a cell of the HR file, unformatted (numbers stay
 * numbers, dates stay Excel serials).
 */
final class HrCell
{
    /**
     * A formula gives the result Excel saved with it. It is never calculated
     * here: HR's lookups point to other workbooks and sheets we do not have.
     * An Excel error (#N/A, #REF!...) means "no value".
     */
    public static function value(Cell $cell): mixed
    {
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();
        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        }

        return is_string($value) && array_key_exists($value, DataType::getErrorCodes()) ? null : $value;
    }
}
