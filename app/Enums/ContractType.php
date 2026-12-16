<?php

declare(strict_types=1);

namespace App\Enums;

/** Fixed short list: employment contract type. */
enum ContractType: string
{
    case Labour = 'LABOUR';
    case Staff = 'STAFF';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
