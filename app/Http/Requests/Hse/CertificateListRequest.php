<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

final class CertificateListRequest extends HseListRequest
{
    protected function permission(): string
    {
        return 'safety.certificates.view';
    }
}
