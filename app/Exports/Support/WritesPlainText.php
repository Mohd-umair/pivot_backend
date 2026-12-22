<?php

declare(strict_types=1);

namespace App\Exports\Support;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/**
 * For exports that repeat text from an uploaded file (use with
 * WithCustomValueBinder): text starting with "=" stays text. As a live formula
 * it could break the download, or run when the report is opened.
 */
trait WritesPlainText
{
    public function bindValue(Cell $cell, mixed $value): bool
    {
        return (new StringValueBinder)
            ->setNullConversion(false)
            ->setNumericConversion(false)
            ->bindValue($cell, $value);
    }
}
