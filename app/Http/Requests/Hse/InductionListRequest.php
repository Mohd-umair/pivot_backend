<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

final class InductionListRequest extends HseListRequest
{
    protected function permission(): string
    {
        return 'safety.inductions.view';
    }
}
