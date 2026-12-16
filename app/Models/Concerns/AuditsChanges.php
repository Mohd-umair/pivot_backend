<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Every create / update / delete goes to activity_log with old and new values
 * (the profile's History tab reads it).
 *
 * Encrypted columns MUST be listed in auditExcept(): otherwise their decrypted
 * value would be copied in plain text into the activity log.
 */
trait AuditsChanges
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept($this->auditExcept())
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName($this->auditLogName());
    }

    protected function auditLogName(): string
    {
        return 'records';
    }

    /** @return list<string> attributes never written to the activity log */
    protected function auditExcept(): array
    {
        return [];
    }
}
