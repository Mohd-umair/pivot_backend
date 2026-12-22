<?php

declare(strict_types=1);

namespace App\Http\Requests\Erp;

use Illuminate\Foundation\Http\FormRequest;

/** POST erp-sync/runs (route group: can:erp.sync). */
final class StartErpSyncRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['dry_run' => ['sometimes', 'boolean']];
    }

    public function dryRun(): bool
    {
        return $this->boolean('dry_run');
    }
}
