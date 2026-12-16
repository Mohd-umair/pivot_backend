<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** What an uploaded file is, which decides who may download it. */
enum FileCategory: string
{
    use HasValues;

    case Photo = 'photo';
    case IdentityDocument = 'identity_document';
    case Certificate = 'certificate';
    case HealthRegister = 'health_register';
    case Import = 'import';
    case Logo = 'logo';
}
