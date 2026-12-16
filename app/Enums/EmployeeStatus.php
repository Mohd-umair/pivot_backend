<?php

declare(strict_types=1);

namespace App\Enums;

/** Lifecycle status of an employee record. */
enum EmployeeStatus: string
{
    case Active = 'active';
    case OnLeave = 'on_leave';
    case Left = 'left';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
