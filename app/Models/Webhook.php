<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Outgoing webhook: domain events are POSTed to `url`, signed with `secret` (encrypted at rest). */
#[Fillable(['company_id', 'url', 'events', 'secret', 'is_active'])]
#[Hidden(['secret'])]
class Webhook extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'last_delivered_at' => null];

    protected function casts(): array
    {
        return [
            'events' => 'array',
            'secret' => 'encrypted',
            'is_active' => 'boolean',
            'last_delivered_at' => 'datetime',
        ];
    }

    protected function auditLogName(): string
    {
        return 'settings';
    }

    /** @return list<string> */
    protected function auditExcept(): array
    {
        return ['secret'];
    }
}
