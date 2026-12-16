<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** A helmet QR tag. Only one active tag per employee; lost or revoked codes stop working. */
enum HelmetTagStatus: string
{
    use HasValues;

    case Active = 'active';
    case Lost = 'lost';
    case Revoked = 'revoked';
}
